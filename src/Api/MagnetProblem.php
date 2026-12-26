<?php

namespace TryHackX\MagnetLink\Api;

use Laminas\Diactoros\Response\JsonResponse;
use RuntimeException;

class MagnetProblem extends RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public function response(): JsonResponse
    {
        return new JsonResponse(['success' => false, 'error' => $this->error, 'message' => $this->getMessage()], $this->status);
    }
}
