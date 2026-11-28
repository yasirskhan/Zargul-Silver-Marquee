<?php
declare(strict_types=1);

use Hafzatech\Central\InstallationRegistry;
use Hafzatech\Central\RegistrationError;
use Hafzatech\Central\InstallationStatusService;

require dirname(__DIR__).'/src/InstallationRegistry.php';
require dirname(__DIR__).'/src/InstallationStatusService.php';
require dirname(__DIR__).'/src/CentralInstallationApiHttpPolicy.php';
require dirname(__DIR__).'/src/SupportTicketIngress.php';
require dirname(__DIR__).'/src/SignedGrantDeliveryService.php';
require dirname(__DIR__).'/src/CentralInstallationSignedStatusResponse.php';
require dirname(__DIR__).'/src/SupportReplyPullService.php';
require dirname(__DIR__).'/signing/Ed25519SupportReplyPageCodec.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

// No routes available until central deployment operators explicitly enable them.
// TLS must be terminated with HTTPS=on or SERVER_PORT=443 by trusted server config;
// untrusted X-Forwarded-Proto headers are intentionally ignored.
if (getenv('CENTRAL_API_ENABLED') !== 'true') reply(503, ['api_version' => 'v1', 'error' => 'service_not_enabled']);
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$localTestHost = in_array(($_SERVER['HTTP_HOST'] ?? ''), ['127.0.0.1:9002','127.0.0.1'], true);
$supportTestHost = getenv('CENTRAL_SUPPORT_HTTP_TEST_ENABLED') === 'true'
    && $localTestHost
    && in_array($requestPath, ['/api/v1/support/tickets','/api/v1/support/replies/pull'], true);
$signedStatusTestHost = getenv('CENTRAL_SIGNED_STATUS_TEST_ENABLED') === 'true'
    && $localTestHost && $requestPath === '/api/v1/installations/status';
if (!$supportTestHost && !$signedStatusTestHost
    && !\Hafzatech\Central\CentralInstallationApiHttpPolicy::trustedHost($_SERVER)) {
    reply(403, ['api_version'=>'v1','error'=>'trusted_https_host_required']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['api_version' => 'v1', 'error' => 'method_not_allowed']);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!in_array($path, ['/api/v1/installations/challenge', '/api/v1/installations/register', '/api/v1/installations/status','/api/v1/support/tickets','/api/v1/support/replies/pull'], true)) {
    reply(404, ['api_version' => 'v1', 'error' => 'not_found']);
}
if (!\Hafzatech\Central\CentralInstallationApiHttpPolicy::acceptsJson($_SERVER['CONTENT_TYPE'] ?? null)) {
    reply(415, ['api_version' => 'v1', 'error' => 'json_required']);
}
$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) reply(413, ['api_version' => 'v1', 'error' => 'request_too_large']);
try {
    $request = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($request) || array_is_list($request)) throw new RegistrationError('invalid_request', 422);
    $dsn = getenv('CENTRAL_DB_DSN');
    $username = getenv('CENTRAL_DB_USERNAME');
    $password = getenv('CENTRAL_DB_PASSWORD');
    if (!$dsn || !$username || $password === false) throw new RuntimeException('central database not configured');
    $db = new PDO($dsn, $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $registry = new InstallationRegistry($db);
    if ($path === '/api/v1/installations/challenge') {
        if (!is_string($request['enrollment_id'] ?? null) || !is_string($request['enrollment_token'] ?? null)) {
            throw new RegistrationError('invalid_request', 422);
        }
        reply(200, $registry->challenge($request['enrollment_id'], $request['enrollment_token']));
    }
    if ($path === '/api/v1/installations/status') {
        $signedTest = getenv('CENTRAL_SIGNED_STATUS_TEST_ENABLED') === 'true'
            && str_contains((string)$dsn, '_test');
        if (!$signedTest) {
            reply(200, (new InstallationStatusService($db))->check($request));
        }
        $key = base64_decode((string)getenv('CENTRAL_SUPPORT_TEST_KEY'), true);
        $root = dirname(__DIR__, 2);
        $private = base64_decode(strtr(trim((string)file_get_contents($root.'/backend/storage/app/browser-e2e-license-private.key')), '-_', '+/'), true);
        $public = trim((string)file_get_contents($root.'/backend/storage/app/browser-e2e-license-public.key'));
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            || !is_string($private) || strlen($private) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
            || $public === '') {
            throw new RuntimeException('test license keys unavailable');
        }
        $open = static function (string $raw) use ($key): string {
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $body = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open($body, $nonce, $key);
            if (!is_string($plain)) throw new RuntimeException('sealed grant unavailable');
            return $plain;
        };
        $b64 = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $delivery = new \Hafzatech\Central\SignedGrantDeliveryService(
            $db, new InstallationStatusService($db), $open, ['browser-e2e-fixture'=>$public]);
        $signer = static function (array $claim) use ($private, $b64): array {
            $raw = json_encode($claim, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            return ['key_id'=>'browser-e2e-fixture', 'payload'=>$b64($raw),
                'signature'=>$b64(sodium_crypto_sign_detached(
                    "HAFZATECH-INSTALL-STATUS-RECEIPT-V1\n".$raw, $private))];
        };
        $response = new \Hafzatech\Central\CentralInstallationSignedStatusResponse(
            new InstallationStatusService($db), $signer,
            ['browser-e2e-fixture'=>$public], true, $delivery);
        reply(200, $response->check($request));
    }
    if ($path === '/api/v1/support/replies/pull') {
        if (getenv('CENTRAL_SUPPORT_HTTP_TEST_ENABLED') !== 'true'
            || !str_contains((string)$dsn, '_test')) {
            throw new RegistrationError('support_http_not_enabled', 403);
        }
        $key = base64_decode((string)getenv('CENTRAL_SUPPORT_TEST_KEY'), true);
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('support test key not configured');
        }
        $open = static function (string $raw) use ($key): string {
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $body = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open($body, $nonce, $key);
            if (!is_string($plain)) throw new RuntimeException('support reply unavailable');
            return $plain;
        };
        $pull = new \Hafzatech\Central\SupportReplyPullService(
            $db, new InstallationStatusService($db), $open);
        $result = $pull->pull($request);
        $privateFile = dirname(__DIR__, 2).'/backend/storage/app/browser-e2e-license-private.key';
        if (!is_file($privateFile)) throw new RuntimeException('test signer unavailable');
        $secret = base64_decode(strtr(trim((string)file_get_contents($privateFile)), '-_', '+/'), true);
        if (!is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('test signer invalid');
        }
        $page = ['api_version'=>'v1','next_cursor'=>$result['next_cursor'],'messages'=>$result['messages']];
        $signed = \Hafzatech\Signing\Ed25519SupportReplyPageCodec::sign(
            $page, $request['customer_id'], $request['installation_id'],
            $request['nonce'], (int)$request['cursor'], 'browser-e2e-fixture', $secret);
        reply(200, ['api_version'=>'v1','signed_page'=>$signed]);
    }
    if ($path === '/api/v1/support/tickets') {
        if (getenv('CENTRAL_SUPPORT_HTTP_TEST_ENABLED') !== 'true'
            || !str_contains((string)$dsn, '_test')) {
            throw new RegistrationError('support_http_not_enabled', 403);
        }
        $key = base64_decode((string)getenv('CENTRAL_SUPPORT_TEST_KEY'), true);
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('support test key not configured');
        }
        $seal = static function (string $raw) use ($key): string {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return $nonce.sodium_crypto_secretbox($raw, $nonce, $key);
        };
        $ingress = new \Hafzatech\Central\SupportTicketIngress(
            $db, new InstallationStatusService($db), $seal);
        reply(201, $ingress->receive($request));
    }
    reply(201, $registry->register($request));
} catch (RegistrationError $e) {
    reply($e->httpStatus, ['api_version' => 'v1', 'error' => $e->errorCode]);
} catch (Throwable $e) {
    // Keep database and signing details out of externally-visible responses.
    error_log('Central installation API failure: '.get_class($e).' '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());
    reply(500, ['api_version' => 'v1', 'error' => 'internal_error']);
}
