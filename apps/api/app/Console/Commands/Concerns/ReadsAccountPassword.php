<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Reads a new password (null, after printing why, when it is wrong) for an account command: from the environment variable named by --password-env, or typed twice at a hidden prompt. Checked against the password rules. */
trait ReadsAccountPassword
{
    private function readPassword(): ?string
    {
        $variable = (string) $this->option('password-env');

        if ($variable !== '') {
            $password = (string) getenv($variable);
        } else {
            $password = (string) $this->secret(__('access.command.ask_password'));
            if ($password !== (string) $this->secret(__('access.command.ask_password_again'))) {
                $this->components->error(__('access.command.password_mismatch'));

                return null;
            }
        }

        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::min((int) config('rbac.password_min_length'))]]);
        if ($validator->fails()) {
            $this->components->error($validator->errors()->first('password'));

            return null;
        }

        return $password;
    }
}
