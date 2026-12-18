<?php

/**
 * API-ATTRAPPE für Tests — NICHT der SilentShield-Dienst.
 *
 * Start: php -S 127.0.0.1:8099 Tests/Fixtures/ApiStub/router.php
 *
 *  POST /v1/verify   Header `api-key` muss STUB_SECRET sein (sonst 401). Urteil nach Präfix der Nonce:
 *                    human-… → 200 human · suspicious-… → 200 suspicious · bot-… → 403 bot ·
 *                    outage-… → 503 ohne Urteil · ratelimit-… → 429 rate_limited · quota-… → 429 quota_exceeded ·
 *                    alles andere → 400 bot (unbekannte Nonce).
 *  POST/DELETE /stub/rate-limit   schaltet „Rate-Topf voll“ an/aus: dann antwortet JEDER Verify-Aufruf (auch ohne
 *                    Nonce) 429 rate_limited — so, wie es ein Angreifer mit vielen Absendungen herbeiführt.
 *  GET  /stub/form-key   form_key der letzten Prüfung (`<none>` ohne Feld), SIL-2786.
 *  GET  /client.js   Ersatz-Widget: setzt in jedes <form> ein verstecktes behavior_nonce. Wert aus dem Fragment der
 *                    Seite (#nonce=bot-1), sonst "human-e2e"; #nonce=none setzt keines (Widget lief nicht).
 *  GET  /stub/calls  bisher empfangene Verify-Aufrufe (JSON-Liste der Nonces), DELETE leert sie (und schaltet
 *                    „Rate-Topf voll“ ab).
 *
 * Der Aufruflog liegt neben dem Betriebssystem-Temp (eine Datei je Port), damit parallele Läufe sich nicht mischen.
 */

declare(strict_types=1);

const STUB_SECRET = 'test-secret';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$logFile = sys_get_temp_dir() . '/silentshield-typo3-stub-' . ($_SERVER['SERVER_PORT'] ?? '0') . '.json';
$rateLimitFlag = $logFile . '.rate-limited';

header('Access-Control-Allow-Origin: *');

$json = static function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
};

if ($path === '/stub/calls') {
    if ($method === 'DELETE') {
        @unlink($logFile);
        @unlink($rateLimitFlag);
        $json(200, []);
        return;
    }
    $json(200, is_file($logFile) ? (json_decode((string) file_get_contents($logFile), true) ?: []) : []);
    return;
}

$formKeyFile = $logFile . '.form-key';
if ($path === '/stub/form-key') {
    header('Content-Type: text/plain');
    echo is_file($formKeyFile) ? (string) file_get_contents($formKeyFile) : '';
    return;
}

if ($path === '/stub/rate-limit') {
    if ($method === 'DELETE') {
        @unlink($rateLimitFlag);
    } else {
        touch($rateLimitFlag);
    }
    $json(200, ['rateLimited' => is_file($rateLimitFlag)]);
    return;
}

if ($path === '/client.js') {
    header('Content-Type: application/javascript');
    echo <<<'JS'
(function () {
  var m = /nonce=([A-Za-z0-9_-]+)/.exec(location.hash || '');
  var value = m ? m[1] : 'human-e2e';
  window.__silentshieldStubLoaded = true;
  if (value === 'none') return;
  document.querySelectorAll('form').forEach(function (form) {
    var input = form.querySelector('input[name="behavior_nonce"]');
    if (!input) {
      input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'behavior_nonce';
      form.appendChild(input);
    }
    input.value = value;
  });
})();
JS;
    return;
}

if ($path === '/v1/verify' && $method === 'POST') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $nonce = is_array($body) ? (string) ($body['nonce'] ?? '') : '';
    $calls = is_file($logFile) ? (json_decode((string) file_get_contents($logFile), true) ?: []) : [];
    $calls[] = $nonce;
    file_put_contents($logFile, json_encode($calls), LOCK_EX);
    // SIL-2786: form_key der letzten Prüfung (`<none>`, wenn das Feld fehlt) — GET /stub/form-key.
    file_put_contents($formKeyFile, is_array($body) && array_key_exists('form_key', $body) ? (string) $body['form_key'] : '<none>');

    if (is_file($rateLimitFlag)) {
        // Wie der Dienst: der Rate-Limiter antwortet vor jeder Prüfung der Nonce.
        $json(429, ['error' => 'rate_limited']);
        return;
    }
    if (($_SERVER['HTTP_API_KEY'] ?? '') !== STUB_SECRET) {
        $json(401, ['ok' => false, 'code' => 'invalid_api_key']);
        return;
    }
    if (str_starts_with($nonce, 'human-')) {
        $json(200, ['ok' => true, 'verdict' => 'human', 'confidence' => 0.97]);
    } elseif (str_starts_with($nonce, 'suspicious-')) {
        $json(200, ['ok' => true, 'verdict' => 'suspicious', 'confidence' => 0.5]);
    } elseif (str_starts_with($nonce, 'bot-')) {
        $json(403, ['ok' => false, 'verdict' => 'bot', 'confidence' => 0.99]);
    } elseif (str_starts_with($nonce, 'ratelimit-')) {
        $json(429, ['error' => 'rate_limited']);
    } elseif (str_starts_with($nonce, 'quota-')) {
        $json(429, ['error' => 'quota_exceeded', 'month' => ['ResetSecs' => 86400]]);
    } elseif (str_starts_with($nonce, 'outage-')) {
        $json(503, ['ok' => false, 'code' => 'internal_error']);
    } else {
        $json(400, ['ok' => false, 'verdict' => 'bot', 'error' => 'unknown nonce']);
    }
    return;
}

$json(404, ['ok' => false]);
