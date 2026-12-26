@echo off
rem Laravel's own sail script needs WSL2. This is the same shortcut for plain Windows.
setlocal
cd /d "%~dp0"

if /i "%~1"=="dev" goto dev
if /i "%~1 %~2 %~3"=="composer run dev" goto dev
if /i "%~1 %~2"=="composer dev" goto dev
rem node_modules is installed for Windows, so npm runs here and not in the container.
if /i "%~1"=="npm" goto host
if /i "%~1"=="npx" goto host
if /i "%~1"=="artisan" goto artisan
if /i "%~1"=="test" goto phpartisan
if /i "%~1"=="tinker" goto phpartisan
if /i "%~1"=="php" goto app
if /i "%~1"=="composer" goto app
docker compose %*
exit /b

:artisan
docker compose exec laravel.test php %*
exit /b

:phpartisan
docker compose exec laravel.test php artisan %*
exit /b

:app
docker compose exec laravel.test %*
exit /b

:host
call %*
exit /b

:dev
docker compose up -d || exit /b
docker compose exec -T laravel.test php artisan horizon:status || docker compose exec -d laravel.test php artisan horizon || exit /b
npm run dev
