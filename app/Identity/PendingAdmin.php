<?php

namespace App\Identity;

use App\Models\Admin;

final class PendingAdmin
{
    private const string KEY = 'admin.pending';

    private const int MINUTES = 10;

    public function remember(Admin $admin): void
    {
        session()->put(self::KEY, ['id' => $admin->id, 'at' => now()->getTimestamp()]);
    }

    public function get(): ?Admin
    {
        $pending = session()->get(self::KEY);

        if (! is_array($pending) || ! is_int($pending['id'] ?? null) || ! is_int($pending['at'] ?? null)) {
            return null;
        }

        if ($pending['at'] < now()->subMinutes(self::MINUTES)->getTimestamp()) {
            return null;
        }

        $admin = Admin::find($pending['id']);

        return $admin?->hasFinishedSetup() ? $admin : null;
    }

    public function forget(): void
    {
        session()->forget(self::KEY);
    }
}
