<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

use Merchabase\ApiError;
use Merchabase\Validation;

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}
function rejects(callable $work): void
{
    try {
        $work();
    } catch (ApiError $error) {
        check($error->status === 422, 'Expected validation error');
        return;
    }
    throw new RuntimeException('Expected rejection');
}

check(Validation::decimal('0.10', 'price') === '0.10', 'Preserve decimal text');
check(Validation::decimal('0.125', 'quantity', true) === '0.125', 'Allow fractional quantity');
check(Validation::decimal(0, 'price') === '0', 'Allow zero price');
foreach (['-1', '1e5', 'NaN', '1,25', ' 1', '01', str_repeat('9', 39), 0.1, [], null] as $value) {
    rejects(fn () => Validation::decimal($value, 'price'));
}
rejects(fn () => Validation::decimal('0.000', 'quantity', true));
check(Validation::date('2024-02-29', 'date') === '2024-02-29', 'Valid leap year');
foreach (['2025-02-29', '2026-13-01', '0000-01-01', '2026-1-1', null, []] as $date) {
    rejects(fn () => Validation::date($date, 'date'));
}
check(Validation::id('12345678901234567890') === '12345678901234567890', 'Large IDs remain strings');
foreach (['0', '-1', '1 OR 1=1', '1.0', [], null] as $id) {
    rejects(fn () => Validation::id($id));
}
check(Validation::text(' Name ', 'name', 150, true) === 'Name', 'Trim text');
check(Validation::text(str_repeat('界', 150), 'name', 150, true) !== null, 'Character lengths');
rejects(fn () => Validation::text(str_repeat('界', 151), 'name', 150, true));
rejects(fn () => Validation::text('  ', 'name', 150, true));
rejects(fn () => Validation::text("A\0B", 'name', 150, true));
rejects(fn () => Validation::fields(['id' => 1], ['name']));
rejects(fn () => Validation::fields([], ['name'], ['name']));
check(Validation::text(null, 'phone', 30) === null, 'Optional value');
echo "PASS: {$checks} validation checks\n";
