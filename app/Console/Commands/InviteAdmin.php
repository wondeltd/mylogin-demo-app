<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class InviteAdmin extends Command
{
    protected $signature = 'admin:invite';

    protected $description = 'Create an admin account and print a link, valid for 24 hours, to set its email, password and authenticator app.';

    public function handle(): int
    {
        $admin = Admin::create();

        $this->line(URL::temporarySignedRoute('admin.setup', now()->addDay(), ['admin' => $admin->id]));

        return self::SUCCESS;
    }
}
