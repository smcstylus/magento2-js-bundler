<?php
/**
 * SMCstylus_JsBundler – signed collect token (admin id, expiry, admin origin).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Framework\App\RequestInterface;
use SMCstylus\MainCore\Model\Security\SignedToken;

class CollectToken
{
    public const PURPOSE = 'smc_jsbundler_collect';
    public const TTL = 600;
    public const PARAM = 'smcjsb';

    public function __construct(private readonly SignedToken $signedToken)
    {
    }

    /**
     * Token "<adminUserId>|<expiresUnix>|<adminOrigin>.<signature>".
     */
    public function issue(int $adminId, string $origin, ?int $now = null): string
    {
        $payload = $adminId . '|' . (($now ?? time()) + self::TTL) . '|' . $origin;

        return $payload . '.' . $this->signedToken->sign(self::PURPOSE, $payload);
    }

    /**
     * Content of a genuine token, null for anything else (tampered, other purpose, malformed origin, expired).
     *
     * @param bool $checkExpiry false when only the issue time is needed (finishing a run that outlived the token)
     * @return array{admin: int, expires: int, issued: int, origin: string}|null
     */
    public function parse(string $token, bool $checkExpiry = true, ?int $now = null): ?array
    {
        $dot = strrpos($token, '.');
        if ($dot === false || strlen($token) > 512) {
            return null;
        }
        $payload = substr($token, 0, $dot);
        $parts = explode('|', $payload, 3);
        if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])
            || !preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?$#', $parts[2])
            || !$this->signedToken->verify(self::PURPOSE, $payload, substr($token, $dot + 1))
            || ($checkExpiry && (int)$parts[1] < ($now ?? time()))
        ) {
            return null;
        }

        return ['admin' => (int)$parts[0], 'expires' => (int)$parts[1], 'issued' => (int)$parts[1] - self::TTL, 'origin' => $parts[2]];
    }

    /**
     * @return array{admin: int, expires: int, issued: int, origin: string}|null
     */
    public function fromRequest(RequestInterface $request): ?array
    {
        $raw = $request->getParam(self::PARAM);

        return is_string($raw) && $raw !== '' ? $this->parse($raw) : null;
    }
}
