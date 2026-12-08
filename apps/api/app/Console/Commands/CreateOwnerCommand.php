<?php

namespace App\Console\Commands;

use App\Actions\Users\CreateUserAction;
use App\Console\Commands\Concerns\ReadsAccountPassword;
use App\Enums\Role;
use App\Exceptions\Domain\AccessException;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * U-01: creates the first owner account. There is no default password anywhere (not in code, a seeder or a migration): the password is typed
 * at the prompt (hidden, asked twice), or read from the environment variable named by --password-env (never from the command line, which
 * shows in the process list). It refuses once an owner exists; further accounts are made from the Users screen.
 */
class CreateOwnerCommand extends Command
{
    use ReadsAccountPassword;

    protected $signature = 'user:create-owner
        {--name= : Full name}
        {--email= : E-mail address (the sign-in name)}
        {--password-env= : Name of an environment variable holding the password (for scripts); omit to be asked}';

    protected $description = 'Create the first owner account (asks for the password; no default password exists).';

    public function handle(CreateUserAction $create): int
    {
        if (User::query()->where('role', Role::Owner->value)->exists()) {
            $this->components->error(AccessException::ownerAlreadyExists()->getMessage());

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: $this->ask(__('access.command.ask_name')));
        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask(__('access.command.ask_email')))));
        $password = $this->readPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')]],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $user = $create($name, $email, $password, Role::Owner);
        $this->components->info(__('access.command.owner_created', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
