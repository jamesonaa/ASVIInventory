<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phone setup — ASVI Inventory</title>
    <style>
        body { margin: 0; font-family: "IBM Plex Sans", system-ui, -apple-system, "Segoe UI", sans-serif; background: #F5F2EA; color: #1f2933; line-height: 1.5; }
        main { max-width: 640px; margin: 0 auto; padding: 20px 16px 40px; }
        h1 { color: #082B51; font-size: 1.4rem; margin: 0 0 4px; }
        h2 { color: #082B51; font-size: 1.05rem; margin: 0 0 8px; }
        .lead { color: #5b6573; margin: 0 0 18px; }
        .card { background: #fff; border: 1px solid #e3ded2; border-radius: 12px; padding: 16px; margin-bottom: 14px; }
        .btn { display: block; text-align: center; background: #082B51; color: #fff; text-decoration: none; font-weight: 700; padding: 14px; border-radius: 10px; margin: 10px 0 4px; }
        .btn.gold { background: #F6B719; color: #082B51; }
        ol { padding-left: 20px; margin: 8px 0 0; }
        li { margin-bottom: 6px; }
        code { background: #f0ece2; padding: 1px 5px; border-radius: 4px; word-break: break-all; }
        .muted { color: #5b6573; font-size: .85rem; }
    </style>
</head>
<body>
<main>
    <h1>Set up your phone for QR scanning</h1>
    <p class="lead">Do this once on each phone. It lets the ASVI Inventory scanner use your phone's camera on the office Wi-Fi.</p>

    <div class="card">
        <h2>1. Download the ASVI certificate</h2>
        <a class="btn" href="{{ asset('asvi-local-ca.crt') }}" download="ASVI-Local-CA.crt">Download certificate</a>
        <p class="muted">It is called <b>ASVI Local CA</b>. It only makes your phone trust this PC's inventory address.<br>
            Fingerprint (SHA-256) starts with <code>CC:C1:8B:29:D2:CC</code> and ends with <code>2C:24:21:75:05</code>.</p>
    </div>

    <div class="card">
        <h2>2a. Android: install it</h2>
        <ol>
            <li>Open <b>Settings</b> &rsaquo; <b>Security</b> (or <b>Security &amp; privacy</b>) &rsaquo; <b>More security settings</b> &rsaquo; <b>Encryption and credentials</b>.</li>
            <li>Tap <b>Install a certificate</b> &rsaquo; <b>CA certificate</b> &rsaquo; <b>Install anyway</b>.</li>
            <li>Pick <b>ASVI-Local-CA.crt</b> from Downloads. Unlock with your PIN if asked.</li>
        </ol>
        <p class="muted">The menu names differ a little by brand. Search Settings for "certificate" if you can't find it.</p>
    </div>

    <div class="card">
        <h2>2b. iPhone: install and turn it on</h2>
        <ol>
            <li>Open this page in <b>Safari</b> and tap <b>Download certificate</b>, then <b>Allow</b>.</li>
            <li>Open <b>Settings</b> &rsaquo; <b>Profile Downloaded</b> &rsaquo; <b>Install</b> (enter your passcode) &rsaquo; <b>Install</b> &rsaquo; <b>Done</b>.</li>
            <li>Open <b>Settings</b> &rsaquo; <b>General</b> &rsaquo; <b>About</b> &rsaquo; <b>Certificate Trust Settings</b> and turn on <b>ASVI Local CA</b>.</li>
        </ol>
    </div>

    <div class="card">
        <h2>3. Open ASVI Inventory</h2>
        <a class="btn gold" href="https://192.168.101.29:8443/login">Open https://192.168.101.29:8443</a>
        <p class="muted">Sign in, then use <b>Scan QR</b> (or New PO &rsaquo; Items &rsaquo; Scan QR). Allow the camera when asked. The phone must be on the office Wi-Fi.</p>
    </div>
</main>
</body>
</html>
