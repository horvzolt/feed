# Installation
1. Create and set up .env file based on .env.example\
```cp .env.example .env```
2. Build and run on docker:\
```docker compose up -d```
3. Log in to container:\
```docker exec -it laravel-app /bin/bash```
4. Install dependencies:\
```composer install```
5. Generate application key:\
```php artisan key:generate```
6. Run migrations and seeders:\
```php artisan migrate```\
```php artisan db:seed```
7. Storage:\
```php artisan storage:link```
8. Optimize cache:\
```php artisan optimize```
