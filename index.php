<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Escape HTML special characters safely.
 */
function h(?string $value, string $fallback = '—'): string
{
  if ($value === null || trim($value) === '') {
    return $fallback;
  }
  return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format a 13-digit CNIC as XXXXX-XXXXXXX-X.
 */
function format_cnic(?string $cnic): string
{
  $digits = preg_replace('/\D/', '', (string) $cnic) ?? '';
  if (strlen($digits) === 13) {
    return substr($digits, 0, 5) . '-' . substr($digits, 5, 7) . '-' . substr($digits, 12, 1);
  }
  return trim((string) $cnic) !== '' ? (string) $cnic : '—';
}

/**
 * Resolve Loan Category display label from StatusModel.LoanCategoryID and LoanCategory list.
 */
function resolve_loan_category(array $status, array $categories): string
{
  $categoryId = $status['LoanCategoryID'] ?? null;
  foreach ($categories as $cat) {
    if (isset($cat['ID']) && (string) $cat['ID'] === (string) $categoryId) {
      $title = trim((string) ($cat['Title'] ?? ''));
      $maxAmount = $cat['MaxAmount'] ?? null;
      if ($title !== '' && $maxAmount !== null && stripos($title, 'upto') === false && stripos($title, 'lac') === false) {
        $lacs = is_numeric($maxAmount) ? round(((float) $maxAmount) / 100000, 2) : null;
        if ($lacs !== null && $lacs > 0) {
          return $title . ' (Upto ' . $lacs . ' Lacs)';
        }
      }
      return $title !== '' ? $title : (string) $categoryId;
    }
  }
  return $categoryId !== null && $categoryId !== '' ? 'Category #' . (string) $categoryId : '—';
}

/**
 * Call the ACAG API server-side via cURL (or stream fallback).
 *
 * @return array{ok:bool, error:string, data:?array}
 */
function fetch_acag_status(string $cnic, string $token): array
{
  $url = ACAG_API_URL . '?cnic=' . rawurlencode($cnic);
  $headers = [
    'Accept: application/json, text/plain, */*',
    'Authorization: Bearer ' . $token,
    'User-Agent: ACAG-Status-Checker-PHP/1.0',
  ];

  $body = '';
  $httpCode = 0;

  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_TIMEOUT => 25,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $result = curl_exec($ch);
    if ($result === false) {
      $err = curl_error($ch);
      curl_close($ch);
      return ['ok' => false, 'error' => 'Connection error: ' . $err, 'data' => null];
    }
    $body = (string) $result;
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
  } else {
    $context = stream_context_create([
      'http' => [
        'method' => 'GET',
        'header' => implode("\r\n", $headers),
        'timeout' => 25,
        'ignore_errors' => true,
      ],
    ]);
    $result = @file_get_contents($url, false, $context);
    if ($result === false) {
      return ['ok' => false, 'error' => 'Unable to reach ACAG API from server.', 'data' => null];
    }
    $body = $result;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
      $httpCode = (int) $m[1];
    }
  }

  $decoded = json_decode($body, true);
  if (!is_array($decoded)) {
    return [
      'ok' => false,
      'error' => "API returned non-JSON response (HTTP {$httpCode}).",
      'data' => null,
    ];
  }

  $headerMsg = $decoded['response_header']['message'] ?? null;
  $headerStatus = $decoded['response_header']['status'] ?? null;

  if ($httpCode >= 400) {
    return [
      'ok' => false,
      'error' => $headerMsg ?: "HTTP {$httpCode}: Request failed. Please verify your access token.",
      'data' => $decoded,
    ];
  }

  if ($headerStatus !== null && $headerStatus !== 'Success') {
    return [
      'ok' => false,
      'error' => $headerMsg ?: 'The API did not return a successful result.',
      'data' => $decoded,
    ];
  }

  return ['ok' => true, 'error' => '', 'data' => $decoded];
}

$serverToken = get_configured_token();

$cnicInput = '';
$errorMsg = '';
$successMsg = '';
$apiData = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $cnicInput = trim((string) ($_POST['cnic'] ?? ''));
  $cleanCnic = preg_replace('/\D/', '', $cnicInput) ?? '';

  if (!preg_match('/^\d{13}$/', $cleanCnic)) {
    $errorMsg = 'Please enter a valid 13-digit CNIC number (with or without dashes).';
  } elseif ($serverToken === '') {
    $errorMsg = 'Server access token is not configured in .env';
  } else {
    $res = fetch_acag_status($cleanCnic, $serverToken);
    if (!$res['ok']) {
      $errorMsg = $res['error'];
    } else {
      $apiData = $res['data'];
      $successMsg = $apiData['response_header']['message'] ?? 'Application details retrieved successfully.';
    }
  }
}

$detail = is_array($apiData['response_detail'] ?? null) ? $apiData['response_detail'] : [];
$status = is_array($detail['StatusModel'] ?? null) ? $detail['StatusModel'] : [];
$categories = is_array($detail['LoanCategory'] ?? null) ? $detail['LoanCategory'] : [];
$hasResult = $apiData !== null && !empty($status);
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Apni Chhat Apna Ghar - Application Status Checker (Unofficial)</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@500;700&family=Poppins:wght@400;500;600;700;800&display=swap"
    rel="stylesheet">
  <style>
    :root {
      --green-dark: #0a4722;
      --green-mid: #0e632f;
      --green-brand: #007a33;
      --green-border: #0b7a38;
      --bg-page: #f0f3f1;
      --text-main: #111827;
      --text-muted: #4b5563;
      --line: #d9e0dc;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: 'Poppins', system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
      background-color: var(--bg-page);
      background-image: radial-gradient(#d8e0db 0.8px, transparent 0.8px);
      background-size: 18px 18px;
      color: var(--text-main);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }

    /* Top Header Banner matching screenshot */
    .top-banner {
      background:
        linear-gradient(105deg, rgba(8, 60, 28, 0.94) 0%, rgba(15, 92, 42, 0.88) 55%, rgba(8, 60, 28, 0.95) 100%),
        repeating-linear-gradient(30deg, #0b4c23 0, #0b4c23 18px, #0f5f2c 18px, #0f5f2c 36px);
      color: #ffffff;
      border-bottom: 3px solid #d4af37;
      padding: 14px 24px;
    }

    .banner-inner {
      max-width: 1200px;
      margin: 0 auto;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
    }

    .brand-left {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .brand-titles h1 {
      margin: 0;
      font-size: clamp(1.15rem, 2.5vw, 1.7rem);
      font-weight: 800;
      letter-spacing: 0.4px;
      line-height: 1.1;
      text-transform: uppercase;
    }

    .brand-titles p {
      margin: 3px 0 0;
      font-size: clamp(0.75rem, 1.4vw, 0.95rem);
      font-weight: 500;
      letter-spacing: 0.6px;
      opacity: 0.95;
      text-transform: uppercase;
    }

    .brand-right {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .urdu-badge {
      background: #0b5d2b;
      border: 1.5px solid #e5b82e;
      border-radius: 6px;
      padding: 4px 12px;
      font-family: 'Noto Nastaliq Urdu', serif;
      font-size: 1rem;
      color: #ffffff;
      line-height: 1.9;
    }

    main {
      width: min(1040px, calc(100% - 28px));
      margin: 22px auto 36px;
      flex: 1;
    }

    /* Unofficial Warning Banner */
    .disclaimer-banner {
      background: #fff8e1;
      border: 1.5px solid #f59e0b;
      border-left: 6px solid #d97706;
      border-radius: 10px;
      padding: 13px 16px;
      margin-bottom: 18px;
      color: #78350f;
      font-size: 0.92rem;
      line-height: 1.55;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    }

    .disclaimer-banner strong {
      color: #92400e;
    }

    /* Input Box Above Output */
    .search-box {
      background: #ffffff;
      border: 1.5px solid #cbd5e1;
      border-top: 4px solid var(--green-brand);
      border-radius: 12px;
      padding: 20px 24px;
      margin-bottom: 22px;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    }

    .search-box h2 {
      margin: 0 0 6px;
      font-size: 1.08rem;
      color: var(--green-dark);
    }

    .search-sub {
      margin: 0 0 14px;
      font-size: 0.88rem;
      color: var(--text-muted);
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 14px;
      align-items: end;
    }

    .field-group label {
      display: block;
      font-size: 0.86rem;
      font-weight: 600;
      margin-bottom: 6px;
      color: #1f2937;
    }

    .field-group input {
      width: 100%;
      padding: 11px 13px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      font: inherit;
      font-size: 0.94rem;
      outline: none;
      transition: border-color 0.15s, box-shadow 0.15s;
    }

    .field-group input:focus {
      border-color: var(--green-brand);
      box-shadow: 0 0 0 3px rgba(0, 122, 51, 0.16);
    }

    .token-note {
      font-size: 0.78rem;
      color: #047857;
      margin-top: 4px;
    }

    .form-actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }

    .btn {
      border: 0;
      border-radius: 8px;
      padding: 11px 20px;
      font: inherit;
      font-size: 0.94rem;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .btn-primary {
      background: var(--green-brand);
      color: #ffffff;
    }

    .btn-primary:hover {
      background: #006229;
    }

    .btn-secondary {
      background: #e5e7eb;
      color: #1f2937;
    }

    .btn-secondary:hover {
      background: #d1d5db;
    }

    .alert-error {
      margin-top: 14px;
      padding: 11px 14px;
      border-radius: 8px;
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #b91c1c;
      font-size: 0.9rem;
    }

    .alert-success {
      margin-top: 14px;
      padding: 10px 14px;
      border-radius: 8px;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      color: #065f46;
      font-size: 0.88rem;
    }

    /* Output Card matching Screenshot (82).png */
    .status-card {
      background: #ffffff;
      border: 2px solid var(--green-border);
      border-radius: 14px;
      padding: 30px 24px 36px;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.05);
    }

    .status-heading {
      text-align: center;
      color: var(--green-brand);
      font-size: clamp(1.25rem, 2.5vw, 1.55rem);
      font-weight: 700;
      margin: 0 0 24px;
    }

    .status-heading .urdu {
      font-family: 'Noto Nastaliq Urdu', serif;
      font-weight: 600;
      margin-left: 6px;
    }

    .status-table-wrap {
      max-width: 580px;
      margin: 0 auto;
      border: 1px solid #e2e8f0;
      overflow-x: auto;
    }

    table.status-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.93rem;
    }

    table.status-table th {
      width: 38%;
      background: var(--green-brand);
      color: #ffffff;
      text-align: left;
      padding: 12px 14px;
      font-weight: 600;
      border-bottom: 1px solid rgba(255, 255, 255, 0.25);
      vertical-align: middle;
    }

    table.status-table td {
      padding: 12px 14px;
      color: #111827;
      border-bottom: 1px solid #e5e7eb;
      vertical-align: middle;
      overflow-wrap: anywhere;
    }

    table.status-table tr:nth-child(odd) td {
      background: #f5f6f7;
    }

    table.status-table tr:nth-child(even) td {
      background: #ffffff;
    }

    table.status-table tr:last-child th,
    table.status-table tr:last-child td {
      border-bottom: 0;
    }

    .val-bold {
      font-weight: 700;
    }

    .empty-placeholder {
      text-align: center;
      color: var(--text-muted);
      padding: 18px 10px;
      font-size: 0.94rem;
    }

    details.extra-details {
      max-width: 580px;
      margin: 20px auto 0;
      font-size: 0.86rem;
    }

    details.extra-details summary {
      cursor: pointer;
      color: var(--green-brand);
      font-weight: 600;
      margin-bottom: 8px;
    }

    pre.raw-json {
      background: #0b1220;
      color: #dbeafe;
      padding: 14px;
      border-radius: 8px;
      overflow-x: auto;
      font-size: 0.8rem;
      margin: 10px 0 0;
    }

    /* Footer */
    footer {
      background: var(--green-dark);
      color: #e5e7eb;
      border-top: 3px solid #d4af37;
      padding: 26px 24px 20px;
      font-size: 0.88rem;
    }

    .footer-inner {
      max-width: 1040px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 20px;
    }

    footer h3 {
      margin: 0 0 8px;
      color: #ffffff;
      font-size: 1rem;
    }

    footer p {
      margin: 0;
      line-height: 1.6;
      color: #d1fae5;
    }

    .social-link {
      display: inline-block;
      margin-top: 8px;
      padding: 8px 14px;
      background: #ffffff;
      color: var(--green-dark);
      font-weight: 700;
      border-radius: 7px;
      text-decoration: none;
    }

    .social-link:hover {
      background: #fef3c7;
    }

    .footer-bottom {
      max-width: 1040px;
      margin: 18px auto 0;
      padding-top: 14px;
      border-top: 1px solid rgba(255, 255, 255, 0.18);
      text-align: center;
      color: #ffffff;
      font-weight: 600;
    }

    @media (max-width: 600px) {
      .status-card {
        padding: 20px 12px 26px;
      }

      table.status-table th,
      table.status-table td {
        padding: 10px;
        font-size: 0.86rem;
      }
    }
  </style>
</head>

<body>

  <header class="top-banner">
    <div class="banner-inner">
      <div class="brand-left">
        <svg width="56" height="56" viewBox="0 0 64 64" fill="none" aria-hidden="true">
          <circle cx="32" cy="32" r="29" stroke="#ffffff" stroke-width="2.2" fill="rgba(255,255,255,0.08)" />
          <path d="M18 35c5-4 9-4 14 0s9 4 14 0" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" />
          <path d="M18 41c5-4 9-4 14 0s9 4 14 0" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" />
          <path d="M32 14a10 10 0 1 0 8.5 15.2A8 8 0 1 1 32 14z" fill="#ffffff" />
          <polygon points="39,17 40.3,20.2 43.8,20.4 41.1,22.6 42,26 39,24.1 36,26 36.9,22.6 34.2,20.4 37.7,20.2"
            fill="#ffffff" />
        </svg>
        <div class="brand-titles">
          <h1>Chief Minister Punjab</h1>
          <p>Apni Chhat Apna Ghar Program</p>
        </div>
      </div>
      <div class="brand-right">
        <svg width="46" height="46" viewBox="0 0 64 64" fill="none" aria-hidden="true">
          <path d="M10 30L32 12L54 30" stroke="#facc15" stroke-width="4" stroke-linecap="round"
            stroke-linejoin="round" />
          <path d="M16 28V52H48V28" stroke="#facc15" stroke-width="3.5" fill="rgba(255,255,255,0.1)" />
          <rect x="25" y="34" width="6" height="6" fill="#facc15" />
          <rect x="33" y="34" width="6" height="6" fill="#facc15" />
        </svg>
        <div class="urdu-badge">اپنی چھت اپنا گھر</div>
      </div>
    </div>
  </header>

  <main>
    <div class="disclaimer-banner" role="alert">
      <strong>Warning / Disclaimer:</strong> This is <strong>NOT</strong> an official page of the
      <em>Apni Chhat Apna Ghar</em> (ACAG) Scheme or the Government of Punjab.
      This is an <strong>unofficial</strong> tool created by <strong>Engineer Qadeer</strong>
      to help applicants check their application status easily.
    </div>

    <section class="search-box" aria-label="Application lookup form">
      <h2>Check Application Status</h2>
      <p class="search-sub">Enter your 13-digit CNIC number below to view the application status.</p>
      <form method="post" action="">
        <div class="form-grid">
          <div class="field-group">
            <label for="cnic">CNIC Number</label>
            <input id="cnic" name="cnic" type="text" inputmode="numeric" maxlength="15"
              placeholder="e.g. 31105-1512516-8 or 3110515125168" value="<?= h($cnicInput, '') ?>" required>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary" type="submit">Check Status</button>
            <a class="btn btn-secondary" href="<?= h($_SERVER['PHP_SELF'] ?? 'index.php', 'index.php') ?>">Clear</a>
          </div>
        </div>
      </form>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert-error" role="alert"><?= h($errorMsg) ?></div>
      <?php elseif ($successMsg !== ''): ?>
        <div class="alert-success" role="status"><?= h($successMsg) ?></div>
      <?php endif; ?>
    </section>

    <section class="status-card" aria-live="polite">
      <h2 class="status-heading">
        Application Status <span class="urdu">(درخواست کا اسٹیٹس)</span>
      </h2>

      <?php if ($hasResult): ?>
        <div class="status-table-wrap">
          <table class="status-table">
            <tbody>
              <tr>
                <th>Application ID</th>
                <td><?= h((string) ($status['ApplicationID'] ?? '')) ?></td>
              </tr>
              <tr>
                <th>Applicant Name</th>
                <td><?= h((string) ($status['ApplicantName'] ?? '')) ?></td>
              </tr>
              <tr>
                <th>S/O, D/O, W/O</th>
                <td><?= h((string) ($status['FatherName'] ?? '')) ?></td>
              </tr>
              <tr>
                <th>CNIC</th>
                <td><?= h(format_cnic((string) ($status['ApplicantCNIC'] ?? ''))) ?></td>
              </tr>
              <tr>
                <th>Application Status</th>
                <td class="val-bold"><?= h((string) ($status['ApplicationStatus'] ?? '')) ?></td>
              </tr>
              <tr>
                <th>Selected MFI</th>
                <td><?= h((string) ($status['SelectedOrgName'] ?? '')) ?></td>
              </tr>
              <tr>
                <th>Loan Category</th>
                <td class="val-bold"><?= h(resolve_loan_category($status, $categories)) ?></td>
              </tr>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p class="empty-placeholder">
          Enter a 13-digit CNIC and access token above, then click <strong>Check Status</strong> to display application
          details here.
        </p>
      <?php endif; ?>
    </section>
  </main>

  <footer>
    <div class="footer-inner">
      <div>
        <h3>About Us</h3>
        <p>
          This unofficial web utility was built by <strong>Engineer Qadeer</strong> to provide
          a fast, clean, and accessible way for applicants to check their Apni Chhat Apna Ghar
          application status. It is not affiliated with any government department.
        </p>
      </div>
      <div>
        <h3>Social Media Accounts</h3>
        <p>Connect with Engineer Qadeer across all social media platforms:</p>
        <a class="social-link" href="https://linktr.ee/Engineer.Qadeer" target="_blank" rel="noopener noreferrer">
          linktr.ee/Engineer.Qadeer
        </a>
      </div>
    </div>
    <div class="footer-bottom">
      Powered by Engineer Qadeer
    </div>
  </footer>

</body>

</html>