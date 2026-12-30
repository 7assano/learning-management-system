<?php

/**
 * Removes the admin role from one user in its own process and database
 * connection. Used by LastAdminConcurrencyTest.
 *
 * Reads a start time (Unix, with fractions) per line and answers each with
 * "removed", "conflict" or an error.
 */

use App\Enums\UserRole;
use App\Models\User;
use App\Services\UserRoleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::findOrFail($argv[1]);
$service = $app->make(UserRoleService::class);

echo 'ready '.DB::selectOne('select connection_id() as id')->id.PHP_EOL;

while (($start = fgets(STDIN)) !== false) {
    while (microtime(true) < (float) $start) {
        // Wait actively, so both workers start as close together as possible.
    }

    try {
        $service->remove($user, $user, UserRole::Admin);
        echo 'removed'.PHP_EOL;
    } catch (ConflictHttpException) {
        echo 'conflict'.PHP_EOL;
    } catch (Throwable $e) {
        echo 'error '.str_replace(PHP_EOL, ' ', $e->getMessage()).PHP_EOL;
    }
}
