<?php

namespace App\Console\Commands;

use App\Actions\Users\SetUserPasswordAction;
use App\Console\Commands\Concerns\ReadsAccountPassword;
use App\Models\User;
use Illuminate\Console\Command;

/** U-01: sets a new password for an account from the server (the recovery path until password reset by e-mail exists). The password is typed at a hidden prompt or read from an environment variable. */
class SetUserPasswordCommand extends Command
{
    use ReadsAccountPassword;

    protected $signature = 'user:set-password
        {email : E-mail address of the account}
        {--password-env= : Name of an environment variable holding the new password; omit to be asked}';

    protected $description = 'Set a new password for an account (asks for it; other sessions of the account end).';

    public function handle(SetUserPasswordAction $setPassword): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->components->error(__('access.command.user_not_found'));

            return self::FAILURE;
        }

        $password = $this->readPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        $setPassword($user, $password);
        $this->components->info(__('access.command.password_set', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
