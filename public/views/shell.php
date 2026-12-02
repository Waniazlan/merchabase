<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Merchabase purchase order workspace">
    <title>Merchabase · Purchasing</title>
    <link rel="stylesheet" href="/assets/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/app.css">
    <script type="module" src="/assets/app.js"></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <a class="brand" href="#dashboard"><span class="brand-mark" aria-hidden="true">m</span><span>merchabase<span class="brand-sub">PURCHASING WORKSPACE</span></span></a>
    <p class="nav-label">WORKSPACE</p>
    <nav id="navigation">
        <a href="#dashboard" data-nav="dashboard"><span aria-hidden="true">▦</span> Overview</a>
        <a href="#orders" data-nav="orders"><span aria-hidden="true">▤</span> Purchase orders</a>
        <a href="#catalogue" data-nav="catalogue"><span aria-hidden="true">▧</span> Supplier catalogue</a>
        <p class="nav-label">MANAGEMENT</p>
        <a href="#suppliers" data-nav="suppliers"><span aria-hidden="true">◇</span> Suppliers</a>
        <a href="#products" data-nav="products"><span aria-hidden="true">□</span> Products</a>
        <a href="#staff" data-nav="staff"><span aria-hidden="true">♧</span> Staff</a>
    </nav>
    <div class="sidebar-bottom"><p>One place for every purchase.</p><button class="exit-button" id="exit-workspace">Close workspace</button></div>
</aside>
<div class="workspace">
    <header class="topbar">
        <button class="btn btn-light mobile-menu" id="menu-toggle" aria-controls="sidebar" aria-expanded="false" aria-label="Toggle navigation">☰</button>
        <span class="breadcrumb-label">Workspace <span aria-hidden="true">/</span> <span id="breadcrumb">Overview</span></span>
        <div class="connection" id="connection" role="status">Connecting…</div>
    </header>
    <main id="main" tabindex="-1"><div class="loading-state" role="status">Loading your workspace…</div></main>
    <footer class="page-footer"><span>Merchabase · Purchase order management</span><span>Local workspace</span></footer>
</div>
<div id="toast" class="toast-message" role="status" aria-live="polite" hidden></div>
<dialog id="editor" aria-labelledby="dialog-title">
    <div class="dialog-head"><div><p class="eyebrow" id="dialog-eyebrow">MANAGEMENT</p><h2 id="dialog-title">Record</h2></div><button type="button" class="close-dialog" aria-label="Close dialog">×</button></div>
    <div id="dialog-body"></div>
</dialog>
<noscript><div class="noscript">Enable JavaScript to use the purchasing workspace.</div></noscript>
</body>
</html>
