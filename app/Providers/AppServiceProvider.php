<?php

namespace App\Providers;

use Google\Client;
use Google\Service\Drive;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (
            app()->environment('production') ||
            str_contains(request()->header('host', ''), 'trycloudflare.com') ||
            str_contains(request()->header('host', ''), 'ngrok') ||
            request()->header('x-forwarded-proto') === 'https' ||
            request()->server('HTTP_X_FORWARDED_PROTO') === 'https' ||
            request()->isSecure()
        ) {
            URL::forceScheme('https');
        }

        Storage::extend('google', function ($app, $config) {
            $options = [];
            if (! empty($config['teamDriveId'])) {
                $options['teamDriveId'] = $config['teamDriveId'];
            }
            if (! empty($config['sharedFolderId'])) {
                $options['sharedFolderId'] = $config['sharedFolderId'];
            } elseif (! empty($config['folderId'])) {
                $options['sharedFolderId'] = $config['folderId'];
            }

            $client = new Client;

            // Prioritize live OAuth token JSON written by /drive/callback over potentially stale .env token
            $tokenFile = storage_path('app/google_drive_token.json');
            $tokenData = null;
            if (file_exists($tokenFile)) {
                $decoded = json_decode((string) @file_get_contents($tokenFile), true);
                if (is_array($decoded)) {
                    $tokenData = $decoded;
                }
            }

            $refreshToken = ! empty($tokenData['refresh_token'])
                ? (string) $tokenData['refresh_token']
                : ($config['refreshToken'] ?? null);

            // Always prioritize User OAuth Refresh Token (personal Google Drive account)
            if (! empty($refreshToken)) {
                $client->setClientId($config['clientId'] ?? '');
                $client->setClientSecret($config['clientSecret'] ?? '');

                if (is_array($tokenData) && ! empty($tokenData['access_token'])) {
                    $client->setAccessToken($tokenData);
                }

                if (empty($client->getAccessToken()) || $client->isAccessTokenExpired()) {
                    $refreshed = $client->fetchAccessTokenWithRefreshToken($refreshToken);
                    if (is_array($refreshed) && isset($refreshed['error'])) {
                        $errDetail = $refreshed['error_description'] ?? $refreshed['error'];
                        throw new \RuntimeException('Google OAuth token refresh failed: '.$errDetail);
                    }
                    if (is_array($refreshed) && ! empty($refreshed['access_token'])) {
                        $merged = array_merge($tokenData ?? [], $refreshed, ['refresh_token' => $refreshToken]);
                        @file_put_contents($tokenFile, json_encode($merged, JSON_PRETTY_PRINT));
                    }
                }
            } elseif (! empty($config['serviceAccountKey']) && file_exists($config['serviceAccountKey'])) {
                $client->setAuthConfig($config['serviceAccountKey']);
                $client->addScope(Drive::DRIVE);
            } else {
                $client->setClientId($config['clientId'] ?? '');
                $client->setClientSecret($config['clientSecret'] ?? '');
            }

            $service = new Drive($client);
            $folder = ! empty($options['sharedFolderId']) ? null : ($config['folder'] ?? 'SwanFlow Drive');
            $adapter = new GoogleDriveAdapter($service, $folder, $options);
            $driver = new Filesystem($adapter);

            return new FilesystemAdapter($driver, $adapter, $config);
        });
    }
}
