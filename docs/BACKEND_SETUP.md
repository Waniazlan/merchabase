# Backend setup and architecture

## Verified local stack

- macOS ARM64; PHP CLI 8.4.10, mbstring and JSON.
- OCI8 3.4.1 compiled for that PHP runtime.
- Oracle Instant Client Basic and SDK 23.26.3 (ARM64).
- Oracle Free 23.5 in the existing `oracle23ai` Docker container.
- Application schema `MERCHABASE` in `FREEPDB1`.

No global PHP configuration was changed. Libraries and build artifacts live in
ignored `.runtime/`; `sh bin/php` loads its OCI8 module for each invocation.
If OCI8 is already installed globally, use ordinary PHP and avoid loading it twice.
Rebuild the extension after changing PHP versions or moving the runtime directory
if linked library paths no longer resolve.

## Fresh-machine installation

1. Install a supported PHP 8.4+ with mbstring, PHP development tools (`phpize`,
   `php-config`), a C compiler, make and autoconf. Use matching CPU architectures.
2. Download Oracle Instant Client Basic and SDK for your platform. For the tested
   ARM64 setup, use the 23.26.3 DMGs from the
   [Oracle ARM64 download page](https://www.oracle.com/database/technologies/instant-client/macos-arm64-downloads.html).
   Verify the published checksums and mount both images.
3. Copy Basic contents and the SDK directory into `.runtime/instantclient`.
   Retain Oracle's license/readme files with the libraries.
4. Download `oci8-3.4.1.tgz` from [PECL OCI8](https://pecl.php.net/package/oci8/3.4.1),
   extract under `.runtime`, and compile:

```sh
mkdir -p .runtime/instantclient
cp -R /Volumes/instantclient-basic-macos.arm64-23.26.3.0.0/. .runtime/instantclient/
cp -R /Volumes/instantclient-sdk-macos.arm64-23.26.3.0.0/sdk .runtime/instantclient/
tar -xzf .runtime/downloads/oci8-3.4.1.tgz -C .runtime
cd .runtime/oci8-3.4.1
phpize
./configure --with-oci8=instantclient,"$(cd ../instantclient && pwd)"
make -j4
cd ../..
sh bin/php -r 'echo phpversion("oci8"), PHP_EOL;'
```

There is no `make install` step: the wrapper loads the local module. Oracle's
DMGs can be unmounted once copied. On other operating systems install a compatible
Oracle client and OCI8 extension according to the
[PHP OCI8 installation manual](https://www.php.net/manual/en/oci8.installation.php).

The tested Basic SHA256 is
`9ad4824c5dca702e6bb68d459e2cd738e6ee1e750c668e54a09a43fee9f5d08a`;
SDK SHA256 is
`e61b71c32ca51a3546a480bd25f9f7ecdae66ac56abec4004c70246cc451d71f`.
These refer to the pinned 23.26.3 DMGs, not future latest downloads.

## Configuration

For a new checkout, copy `.env.example` to `.env`, set permissions to 0600 and fill
in the designated non-system schema credentials. Do not overwrite an existing
configured `.env`. Never commit credentials or put passwords in request payloads.

| Variable | Local value / purpose |
| --- | --- |
| DB_HOST | localhost |
| DB_PORT | 1521 |
| DB_SERVICE_NAME | FREEPDB1 |
| DB_USERNAME | MERCHABASE |
| DB_PASSWORD | Secret supplied through environment or .env |

Process environment variables override `.env`. The local loader supports plain
`KEY=value`, matching single/double outer quotes and full-line comments. It does
not interpolate variables, process escape sequences or strip inline comments.
Do not source `.env` as shell code. Secrets are read by PHP, not printed.

`composer.json` declares runtime requirements and PSR-4 conventions. The API has
no third-party PHP packages and includes a small autoloader, so `composer install`
is not required to start it. Keep `.runtime/` and `vendor/` out of Git.

On a new database follow [database setup](../database/README.md). The current
database is already installed. Do not rerun creation scripts against it.

## Request architecture

`public/index.php` → `Api` (HTTP contract/local access checks) → `MasterService`
or `OrderService` (validation, business rules, transaction boundaries) →
`Database` (bound OCI8 statements) → Oracle.

`Resources` is the fixed identifier/column allowlist. Client input never becomes
a SQL identifier. `Validation` checks JSON field names, scalar types, character
lengths, dates, IDs and decimal values. Data is returned in a consistent envelope.

Every multi-table write uses `OCI_NO_AUTO_COMMIT`, commits only after all work
succeeds and rolls back on any exception. Every request uses a fresh OCI8
connection; an unfinished transaction is rolled back when the connection closes.
Order detail uses one query so header, lines and totals share one Oracle snapshot.

Catalogue mutations and order writes acquire an exclusive catalogue-table lock
with NOWAIT. Staff changes similarly lock STAFF while checking the hierarchy.
This simple local-demo strategy prevents cooperating API requests from racing on
catalogue membership, uniqueness or supervisor cycles. Conflicts return 409 for
the client to retry. It serializes writes and is not a high-throughput design.
The existing FKs protect parent deletion. No new triggers or schema constraints
were added; direct SQL writers must respect the same rules.

Names are required; optional phone/address fields retain the ERD's nullable
behavior. ProductPrice may be absent/null, but any provided value is non-negative.
Catalogue costs and order line prices are required. All amounts are decimal
strings, calculated in Oracle NUMBER arithmetic without PHP float conversion.
No currency or currency-specific rounding rule is invented. Oracle's native
NUMBER precision applies to very large arithmetic results.

## Local-only access and failure handling

No authentication/authorization model was requested for this demonstration.
Loopback binding, local Host checks, same-origin enforcement and JSON-only write
payloads limit browser access. There is no CORS allowance and no session/token
API. A future deployment needs an explicitly designed permission model.

Runtime failures return generic JSON errors and request IDs. Logs contain Oracle
error codes, not SQL text, bound values or credentials. Missing driver/connection
returns 503. Required schema constraints return 409 or 422. No stack traces are
returned to clients. OCI calls have a 10-second timeout once connected.

## Troubleshooting

- Missing OCI8: start with `sh bin/serve`, not bare `php -S`, or install OCI8 globally.
- Connection unavailable: check Docker, port 1521, `.env` and application-schema
  credentials. The API must not use SYS/SYSTEM/PDBADMIN.
- Port 8000 busy: stop the other local server, or run the PHP wrapper manually on
  another loopback port; adjust the test client's BASE if you change ports.
- 409 conflict: finish/retry the competing write, or remove dependencies as appropriate.
- A refused write should not be retried blindly if the connection dropped during
  commit; check whether the order exists before resubmitting.
