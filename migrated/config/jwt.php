<?php
/**
 * MedCare CRM - JSON Web Tokens (PHP 8.3+)
 *
 * Issues and verifies HS256 tokens with firebase/php-jwt. Browsers keep the token
 * of the signed-in user in an HttpOnly cookie; API clients send it as a Bearer token.
 *
 * A token is signed, not encrypted: anyone holding it can read its claims. Never
 * put passwords, national_id, patient data or card data into it.
 *
 * Environment: JWT_SECRET (at least 32 bytes),
 *              JWT_EXP    (token lifetime in seconds).
 *
 * Never print or log the secret or a token.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

// The Docker image keeps dependencies outside the mounted source folder.
(static function (): void {
    $autoload = (getenv('MEDCARE_VENDOR_DIR') ?: __DIR__ . '/../vendor') . '/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    }
})();

const JWT_ALGORITHM        = 'HS256';
const JWT_ISSUER           = 'medcare-crm';
const JWT_COOKIE_NAME      = 'medcare_token';
const JWT_MIN_SECRET_BYTES = 32;

/**
 * @throws RuntimeException if JWT_SECRET is unset or too short.
 */
function jwt_secret(): string
{
    $secret = (string) getenv('JWT_SECRET');

    if (strlen($secret) < JWT_MIN_SECRET_BYTES) {
        throw new RuntimeException('JWT_SECRET must be set and at least ' . JWT_MIN_SECRET_BYTES . ' bytes long.');
    }

    return $secret;
}

/**
 * Token lifetime in seconds.
 *
 * @throws RuntimeException if JWT_EXP is not a positive whole number.
 */
function jwt_lifetime(): int
{
    $seconds = filter_var(getenv('JWT_EXP'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($seconds === false) {
        throw new RuntimeException('JWT_EXP must be a positive number of seconds.');
    }

    return $seconds;
}

/**
 * Creates a signed token that expires JWT_EXP seconds from now.
 *
 * @param array<string, int|string> $claims Application claims. The registered
 *                                          claims iss, iat, nbf and exp are set here.
 *
 * @throws RuntimeException if the JWT settings are invalid or the library is missing.
 */
function jwt_issue(array $claims): string
{
    jwt_require_library();

    $now = time();

    return JWT::encode(
        [
            'iss' => JWT_ISSUER,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + jwt_lifetime(),
        ] + $claims,
        jwt_secret(),
        JWT_ALGORITHM
    );
}

/**
 * Verifies the signature, algorithm, validity period and issuer of a token.
 *
 * @return array<string, mixed>|null The claims, or null if the token is not valid.
 *
 * @throws RuntimeException if the JWT settings are invalid or the library is missing.
 */
function jwt_verify(#[\SensitiveParameter] string $token): ?array
{
    jwt_require_library();

    // Read outside the try block, so that a configuration error is not reported as a bad token.
    $key = new Key(jwt_secret(), JWT_ALGORITHM);

    try {
        $claims = (array) JWT::decode($token, $key);
    } catch (UnexpectedValueException | DomainException | InvalidArgumentException) {
        // Expired, not yet valid, tampered with or malformed.
        return null;
    }

    // The library checks exp only when it is present, so it is required here.
    if (!isset($claims['exp']) || ($claims['iss'] ?? null) !== JWT_ISSUER) {
        return null;
    }

    return $claims;
}

/**
 * @throws RuntimeException if firebase/php-jwt is not installed.
 */
function jwt_require_library(): void
{
    if (!class_exists(JWT::class)) {
        throw new RuntimeException('firebase/php-jwt is not installed. Rebuild the image, or run "composer install".');
    }
}

/**
 * Returns the token sent by the browser, or null if there is none.
 */
function jwt_cookie_token(): ?string
{
    $token = $_COOKIE[JWT_COOKIE_NAME] ?? null;

    return is_string($token) && $token !== '' ? $token : null;
}

/**
 * Returns the Authorization header of the request, or null if there is none.
 */
function jwt_authorization_header(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;

    // Apache does not always copy this header into $_SERVER.
    if ($header === null && function_exists('getallheaders')) {
        $header = array_change_key_case(getallheaders())['authorization'] ?? null;
    }

    return is_string($header) && $header !== '' ? $header : null;
}

/**
 * Makes "Authorization: Bearer <token>" the token of the current request, so that
 * the helpers of includes/auth.php work for API clients. No cookie is sent.
 *
 * Without the header the cookie token stays in place. With any other or
 * malformed header the request has no token.
 */
function jwt_use_authorization_header(): void
{
    $header = jwt_authorization_header();

    if ($header === null) {
        return;
    }

    unset($_COOKIE[JWT_COOKIE_NAME]);

    if (preg_match('/^Bearer[ ]+([A-Za-z0-9_.-]+)$/iD', trim($header), $matches) === 1) {
        $_COOKIE[JWT_COOKIE_NAME] = $matches[1];
    }
}

/**
 * Sends the token cookie. It expires together with the token, so it survives a
 * browser restart for as long as the token is valid.
 */
function jwt_set_cookie(#[\SensitiveParameter] string $token): void
{
    setcookie(JWT_COOKIE_NAME, $token, jwt_cookie_options(time() + jwt_lifetime()));

    // Makes the token visible to the rest of the current request.
    $_COOKIE[JWT_COOKIE_NAME] = $token;
}

function jwt_clear_cookie(): void
{
    setcookie(JWT_COOKIE_NAME, '', jwt_cookie_options(1));
    unset($_COOKIE[JWT_COOKIE_NAME]);
}

/**
 * SameSite=Lax keeps the cookie off cross-site POST requests.
 *
 * @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: string}
 */
function jwt_cookie_options(int $expires): array
{
    return [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}
