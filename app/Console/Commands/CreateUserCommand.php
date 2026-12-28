<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateUserCommand extends Command
{
    protected $signature = 'asvi:create-user
        {email : Sign-in email}
        {--name= : Display name (default: the part of the email before @)}
        {--role=staff : admin, staff, crew_lead, warehouse, project_owner, secretary or technical}
        {--password= : Password (asked for if left out)}';

    protected $description = 'Create a user account, or reset the name, role and password of an existing one';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $role = Role::query()->where('slug', (string) $this->option('role'))->first();
        if ($role === null) {
            $this->error('Unknown role. Use admin, staff, crew_lead, warehouse, project_owner, secretary or technical.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? $this->secret('Password'));
        if (strlen($password) < 6) {
            $this->error('The password must be at least 6 characters.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $isNew = ! $user->exists;
        $user->fill([
            'name' => (string) ($this->option('name') ?: ($user->name ?: ucfirst(explode('@', $email)[0]))),
            'role_id' => $role->id,
            'access' => null, // the role's usual access; change it in Admin Settings, Users
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
        $user->email_verified_at ??= now();
        $user->save();

        $this->info(($isNew ? 'Created' : 'Updated')." {$role->name} account {$email}.");

        return self::SUCCESS;
    }
}
