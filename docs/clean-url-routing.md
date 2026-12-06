## Clean URL routing

### Apache production hosting
Point the document root at `public/` and enable Apache `mod_rewrite` with
`AllowOverride FileInfo` (or an equivalent virtual-host configuration).
The existing `public/.htaccess` keeps MARKAZ's security directives and sends
extensionless page/API requests through `public/index.php`.

### Termux local development
The PHP built-in server does not process Apache `.htaccess`. Start it with
the dedicated router script:

```sh
php -S 127.0.0.1:1883 -t public public/router.php
```

The development router serves existing static assets directly, redirects old
`.html` and public API `.php` URLs to extensionless canonical URLs, blocks
direct PHP source access, and dispatches clean application routes through the
same `public/index.php` front controller.

The PHP built-in server is for local development only. Use Apache (or a
production web server with equivalent routing and access controls) in production.
