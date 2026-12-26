<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Model\MagnetLink;

abstract class MagnetController implements RequestHandlerInterface
{
    public function __construct(protected SettingsRepositoryInterface $settings, protected MagnetAccess $access)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $actor = RequestUtil::getActor($request);
            $reason = $this->access->of($actor);

            if ($reason !== MagnetAccess::OK) {
                throw new MagnetProblem($reason, MagnetAccess::message($reason), 403);
            }

            return new JsonResponse(['success' => true] + $this->answer($request, $actor));
        } catch (MagnetProblem $problem) {
            return $problem->response();
        }
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function answer(ServerRequestInterface $request, User $actor): array;

    protected function needs(string $setting, string $message): void
    {
        if (! $this->settings->get('tryhackx-magnet-link.'.$setting)) {
            throw new MagnetProblem('feature_disabled', $message, 403);
        }
    }

    protected function magnet(mixed $token): MagnetLink
    {
        if (! self::isToken($token)) {
            throw new MagnetProblem('invalid_token', 'Invalid or missing token', 400);
        }

        return MagnetLink::findByToken($token) ?? throw new MagnetProblem('not_found', 'Magnet link not found', 404);
    }

    protected static function isToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/i', $token) === 1;
    }

    protected static function postId(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    protected static function body(ServerRequestInterface $request, string $key): mixed
    {
        return Arr::get((array) $request->getParsedBody(), $key);
    }
}
