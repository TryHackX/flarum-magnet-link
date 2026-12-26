<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Model\MagnetBan;
use TryHackX\MagnetLink\Support\IntSetting;

class ListBansController extends AdminController
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    protected function answer(ServerRequestInterface $request): array
    {
        $minutes = IntSetting::get($this->settings, 'tryhackx-magnet-link.ban_time', 20);

        if ($request->getMethod() === 'DELETE') {
            MagnetBan::query()->whereKey((int) Arr::get($request->getQueryParams(), 'id'))->delete();
        }

        return ['bans' => MagnetBan::query()->where('ban_time', '>', Carbon::now()->subMinutes($minutes))->latest('ban_time')->limit(100)->get()
            ->map(fn (MagnetBan $ban): array => ['id' => $ban->id, 'until' => $ban->ban_time->addMinutes($minutes)->toIso8601String()])->all()];
    }
}
