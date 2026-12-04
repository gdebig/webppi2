<?php

declare(strict_types=1);

namespace Core\Console;

final class StorageSecurer
{
    public const ROOT_HTACCESS = <<<'APACHE'
# Root proyek: tolak semua akses web langsung (penting di WAMP karena berada di bawah www/)
Require all denied
Options -Indexes -ExecCGI -Includes

APACHE;

    public const STORAGE_HTACCESS = <<<'APACHE'
# storage/.htaccess — tolak semua akses web langsung
Require all denied
Options -Indexes -ExecCGI -Includes
<IfModule mod_php.c>
  php_flag engine off
</IfModule>
RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pl .py .cgi .sh .asp .aspx .jsp
RemoveType    .php .phtml .php3 .php4 .php5 .php7 .php8 .phar
SetHandler none
<IfModule mod_headers.c>
  Header set X-Robots-Tag "noindex, nofollow, noarchive"
  Header set X-Content-Type-Options "nosniff"
</IfModule>

APACHE;

    /**
     * Memastikan root .htaccess dan setiap subfolder di bawah storage/ memiliki .htaccess pelindung (SECURITY.md 8.2).
     *
     * @return list<string>
     */
    public function secure(string $projectRoot): array
    {
        $written = [];
        $rootHtaccess = $projectRoot . DIRECTORY_SEPARATOR . '.htaccess';
        file_put_contents($rootHtaccess, self::ROOT_HTACCESS);
        $written[] = $rootHtaccess;

        $dirs = [
            'storage',
            'storage/private',
            'storage/private/fair',
            'storage/private/imports',
            'storage/private/reports',
            'storage/logs',
            'storage/cache',
            'storage/sessions',
            'storage/backups',
        ];

        foreach ($dirs as $rel) {
            $full = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_dir($full)) {
                mkdir($full, 0750, true);
            }
            $ht = $full . DIRECTORY_SEPARATOR . '.htaccess';
            file_put_contents($ht, self::STORAGE_HTACCESS);
            $written[] = $ht;
        }

        return $written;
    }
}
