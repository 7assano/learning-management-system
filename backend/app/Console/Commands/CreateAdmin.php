<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Exceptions\AdminExistsException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Rules\UserRules;
use App\Services\UserRoleService;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Question\Question;

class CreateAdmin extends Command
{
    private const MIN_PASSWORD_LENGTH = 12;

    protected $signature = 'app:create-admin
        {--force : Add an admin although one exists, for example to regain access}';

    protected $description = 'Create the first admin, or make an existing user an admin';

    public function handle(UserRepository $users, UserRoleService $roles): int
    {
        // There is no password option: it would stay in the shell history.
        if (! $this->hasTerminal()) {
            $this->error('This command asks for a password, so it must run in an interactive terminal.');

            return self::FAILURE;
        }

        $force = (bool) $this->option('force');
        $admins = $users->countWithRole(UserRole::Admin);

        if ($admins > 0 && ! $force) {
            return $this->adminExists();
        }

        if ($admins > 0 && ! $this->confirm("Existing admins: {$admins}. They will keep their role. Add another admin?")) {
            return $this->cancelled();
        }

        $email = $this->askForEmail();
        $user = $users->findByEmail($email);

        try {
            if ($user === null) {
                $user = $roles->createAdminFromConsole($this->askForName(), $email, $this->askForPassword(), $force);
            } elseif ($user->hasRole(UserRole::Admin)) {
                $this->info('This user is already an admin. Nothing was changed.');

                return self::SUCCESS;
            } elseif ($this->confirmPromotion($user)) {
                $roles->promoteToAdminFromConsole($user, $force);
            } else {
                return $this->cancelled();
            }
        } catch (AdminExistsException) {
            return $this->adminExists();
        } catch (UniqueConstraintViolationException) {
            $this->error('Someone registered this email just now. Nothing was changed. Run the command again.');

            return self::FAILURE;
        }

        $this->info("User {$user->id} is now an admin.");

        return self::SUCCESS;
    }

    private function hasTerminal(): bool
    {
        // Tests answer the questions without a terminal.
        return $this->input->isInteractive()
            && ($this->laravel->runningUnitTests() || stream_isatty(STDIN));
    }

    private function askForEmail(): string
    {
        do {
            $email = Str::lower(trim((string) $this->ask('Email')));
        } while (! $this->isValid(['email' => $email], ['email' => UserRules::email()]));

        return $email;
    }

    private function askForName(): string
    {
        do {
            $name = trim((string) $this->ask('Name'));
        } while (! $this->isValid(['name' => $name], ['name' => UserRules::name()]));

        return $name;
    }

    private function askForPassword(): string
    {
        do {
            $password = $this->askHidden('Password (at least '.self::MIN_PASSWORD_LENGTH.' characters)');
            $confirmation = $this->askHidden('Repeat the password');
        } while (! $this->isValid(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => UserRules::password(self::MIN_PASSWORD_LENGTH)],
        ));

        return $password;
    }

    /**
     * Like secret(), but never shows the input and keeps spaces, as the login form does.
     */
    private function askHidden(string $label): string
    {
        $question = (new Question($label))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return rtrim((string) $this->output->askQuestion($question), "\r\n");
    }

    private function confirmPromotion(User $user): bool
    {
        $this->warn('This email already has an account:');
        $this->line('  Email:      '.$this->printable($user->email));
        $this->line('  Name:       '.$this->printable($user->name));
        $this->line('  Registered: '.$user->created_at?->toDateTimeString().' '.config('app.timezone'));
        $this->warn('Emails are not verified, so someone else may have registered it. Its password will not change.');

        return $this->confirm('Are you sure this account belongs to the new admin?');
    }

    /**
     * Users choose these values, so they must not be able to style or hide terminal output.
     */
    private function printable(string $text): string
    {
        return OutputFormatter::escape(preg_replace('/\p{C}/u', '?', $text) ?? '?');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<mixed>>  $rules
     */
    private function isValid(array $data, array $rules): bool
    {
        $errors = Validator::make($data, $rules)->errors()->all();

        foreach ($errors as $error) {
            $this->error($error);
        }

        return $errors === [];
    }

    private function adminExists(): int
    {
        $this->error('An admin already exists. Nothing was changed.');
        $this->line('Admins can give the role to others in the application. Use --force only to regain access.');

        return self::FAILURE;
    }

    private function cancelled(): int
    {
        $this->line('Cancelled. Nothing was changed.');

        return self::FAILURE;
    }
}
