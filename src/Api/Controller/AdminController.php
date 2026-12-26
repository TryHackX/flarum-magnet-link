<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;

abstract class AdminController implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        try {
            return new JsonResponse(['success' => true] + $this->answer($request));
        } catch (MagnetProblem $problem) {
            return $problem->response();
        }
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function answer(ServerRequestInterface $request): array;
}
