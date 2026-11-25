<?php

namespace App\Providers;

use App\Auth\LegacyMemberProvider;
use App\Services\LoginSession;
use Illuminate\Database\Events\StatementPrepared;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // CI4 constants that now come from config/.env (see app/Support/constants.php).
        defined('ENVIRONMENT') || define('ENVIRONMENT', config('hanyack.environment'));
        defined('APIKEY') || define('APIKEY', (string) config('hanyack.api_key'));
        defined('MAIN_COM_CODE') || define('MAIN_COM_CODE', (string) config('hanyack.shop_code'));

        $this->app->scoped(LoginSession::class);
    }

    public function boot(): void
    {
        // Rows as associative arrays, like CI4's getResultArray(), so ported code keeps `$row['col']`.
        Event::listen(StatementPrepared::class, function (StatementPrepared $event) {
            $event->statement->setFetchMode(PDO::FETCH_ASSOC);
        });

        // Laravel Auth over the existing members (MySQL PASSWORD() hashes).
        Auth::provider('legacy-member', fn ($app, array $config) => new LegacyMemberProvider($app['hash'], $config['model']));
    }
}
