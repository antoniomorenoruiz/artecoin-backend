# Variables de entorno (`artecoin-backend`)

Copia `.env.example` a `.env` y ajusta lo siguiente para desarrollo local con **Postgres**.

## Base de datos

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=artecoin
DB_USERNAME=postgres
DB_PASSWORD=<tu_contraseña_pgAdmin>
```

La base `artecoin` debe existir en pgAdmin (o `createdb artecoin`).

Alternativa: una sola línea `DATABASE_URL` (tiene prioridad sobre las variables sueltas):

```env
DATABASE_URL=postgresql://postgres:<tu_contraseña_pgAdmin>@127.0.0.1:5432/artecoin
```

## App

```env
APP_KEY=   # php artisan key:generate
APP_URL=http://127.0.0.1:8000
SESSION_DRIVER=file
```

## Después de configurar Postgres

```powershell
cd C:\Users\Usuario\Desktop\web\artecoin-backend
$php = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
& $php artisan migrate
& $php artisan db:seed
& $php artisan serve
```

PHP desde WinGet debe tener `pdo_pgsql` habilitado en `php.ini`. Si cambias extensiones, **reinicia** `artisan serve` (el proceso `-S 127.0.0.1:8000` no recarga `php.ini`).

API de prueba: `http://127.0.0.1:8000/api/entradas`

CORS: el front en `http://localhost:4200` está permitido en `config/cors.php`.