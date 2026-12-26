<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Http\RequestUtil;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Service\TokenRetokenizer;

class RetokenizeController implements RequestHandlerInterface
{
    private const LOCK_KEY = 'tryhackx-magnet-link.retokenize-lock';

    private const HTTP_LIMIT = 5000;

    public function __construct(
        protected TokenRetokenizer $retokenizer,
        protected CacheRepository $cache
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $pending = MagnetLink::count();
        if ($pending > self::HTTP_LIMIT) {
            return new JsonResponse([
                'success' => false,
                'error' => 'too_many_use_cli',
                'count' => $pending,
                'message' => "Too many magnets to re-tokenize over HTTP ({$pending}). Run on the server: php flarum magnet:retokenize",
            ], 422);
        }

        if (! $this->cache->add(self::LOCK_KEY, 1, 300)) {
            return new JsonResponse([
                'success' => false,
                'error' => 'already_running',
                'message' => 'Re-tokenization is already running.',
            ], 409);
        }

        try {
            $count = $this->retokenizer->retokenize();
        } finally {
            $this->cache->forget(self::LOCK_KEY);
        }

        return new JsonResponse([
            'success' => true,
            'count' => $count,
            'scheme' => MagnetLink::TOKEN_SCHEME,
        ]);
    }
}
