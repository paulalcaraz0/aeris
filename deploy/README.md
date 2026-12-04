# Deploy Aeris on one Linux VPS

The application is prepared for staging. These files are templates; no server has been provisioned or published. Replace the example domain and paths before enabling them.

## Server layout and prerequisites

Use a single VPS so PHP and the private YOLO worker see the same recording files. Install Nginx, PostgreSQL, PHP 8.3 or later with Laravel's required extensions and `pdo_pgsql`, Node.js 22 LTS, Composer, and Python 3.11 with venv support. Start with one inference job at a time and benchmark representative footage before increasing concurrency.

Use this layout:

```text
/srv/aeris/current/                 checked-out repository
/srv/aeris/venv/                    Python environment
/srv/aeris/shared/private/          persistent recordings, photos and worker jobs
/srv/aeris/shared/yolo-config/      writable Ultralytics configuration
/srv/aeris/backups/                 private backup destination
```

The `current` directory may be a symlink to a release directory. Keep private storage outside releases. Create directories with ownership/permissions that let `www-data` read the application and write private storage, `backend/storage`, and `backend/bootstrap/cache`. Keep application source and the virtual environment writable only by your deployment account. Do not use world-writable permissions. Both services must have permission to read the Python interpreter and model.

## Install and configure

From the repository root, under your deployment account:

```bash
python3.11 -m venv /srv/aeris/venv
/srv/aeris/venv/bin/python -m pip install -r scripts/requirements-yolo.txt
/srv/aeris/venv/bin/python -m pip check
cd backend
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
cp ../deploy/.env.production.example .env
```

Edit `.env`: set the real HTTPS domain, database credentials and any path changes. The database role should access only the Aeris database. Generate the application key once with `php artisan key:generate`, then preserve it across all releases and backups. Restrict `.env` permissions while allowing PHP to read it. Set only actual proxy IPs/CIDRs in `TRUSTED_PROXIES`; leave it empty with the direct Nginx setup.

The repository contains `yolov8n.pt`. The worker requires the trusted local model to exist before starting; it will not accept arbitrary model paths supplied by API callers. Keep `AI_MODEL_NAME` and the service's `--model` argument identical. Keep `VIDEO_STORAGE_PATH` and the worker's `--storage-root` argument identical.

On the first deployment:

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan aeris:create-admin owner@your-domain.example --name="Site Administrator"
php artisan optimize
```

The administrator command privately prompts for a password of at least 12 characters. It refuses to overwrite an existing account. Normal database seeding creates monitoring settings only. Existing accounts from older deployments are retained: change their demo passwords through account settings or remove them through user management before launching. Never run `DemoUserSeeder` in production; it is blocked there.

The `composer setup` script is for local development, not production; it regenerates the key and installs development packages. Use the commands above for production and preserve the key on updates.

## HTTPS and supervised processes

Obtain a certificate for your domain using your certificate provider's supported process. Edit `deploy/nginx.conf` for the real domain, certificate paths and installed PHP-FPM socket. Only `backend/public` is served. The template redirects HTTP to HTTPS and denies other PHP entry points and hidden files.

Install `deploy/php-upload.ini` in the PHP-FPM configuration for your selected PHP version. Validate Nginx with `nginx -t`, then reload Nginx and PHP-FPM. The defaults support 500 MiB recordings with additional multipart request headroom. If you reduce the limit, update `VIDEO_UPLOAD_MAX_KB` and PHP/Nginx limits together.

Install and enable the service templates after editing paths if necessary:

```bash
sudo cp deploy/aeris-yolo.service /etc/systemd/system/
sudo cp deploy/aeris-scheduler.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now aeris-yolo aeris-scheduler
sudo systemctl status aeris-yolo aeris-scheduler
```

The worker binds only to `127.0.0.1:9100`; do not expose this port through Nginx or the firewall. It runs one inference process with at most three queued jobs. A full queue returns HTTP 429 and keeps the recording available for retry. Increase limits only after memory/CPU measurements, and allow `AI_PROCESSOR_MAX_JOB_AGE` to cover the entire queue wait plus inference time. systemd kills the worker's child processes when the service stops, and the next startup marks interrupted jobs failed so recordings can be retried.

The scheduler runs `analysis:collect` every minute. It saves completed results and failure states without an open browser. Missing jobs, interrupted submission and jobs exceeding the configured deadline become retryable failures. The scheduler also prunes expired access tokens and old terminal worker artifacts. Recordings and saved database results are retained; recordings are removed only through user/admin deletion. Account quotas default to 2 GiB and two active analyses per account. Failed logs/result artifacts are retained for seven days; uncollected or active jobs are protected.

For local development, start the worker with `backend/.venv-yolo/Scripts/python.exe scripts/yolo_server.py` from the repository root and start `php artisan schedule:work` from `backend` in a second terminal. To use sample accounts locally, explicitly run `php artisan db:seed --class=DemoUserSeeder`.

## Check before launch

Run as the same operating-system user as PHP/worker services:

```bash
cd /srv/aeris/current/backend
php artisan aeris:deployment-check --worker
php artisan schedule:list
php artisan analysis:collect
```

The deployment checker rejects debug mode, local/example URLs, missing keys/directories/migrations, demo inference, insecure cookies, invalid resource limits, missing administrators and known demo passwords. `--worker` also checks the private worker health endpoint. This is a configuration check, not a substitute for real inference or HTTPS tests.

Verify the actual staging domain: registration/login, user/admin permissions, token expiry, video upload/playback, real analysis, failure/retry and deletion. Start an analysis, close the browser, wait for collection, then reopen history and confirm completion. Restart the worker during a job and confirm a retryable failure with the recording retained. Test request/file limits, the production PostgreSQL database, concurrent analysis requests and disk/CPU/memory use on representative footage.

Monitor `/up` for PHP health and the private `/health` worker endpoint from the server. Alert when either service stops, the scheduler stops collecting, jobs remain processing near the deadline, inference repeatedly fails, or storage/memory is nearly full. Use `journalctl -u aeris-yolo -u aeris-scheduler` and Laravel logs to investigate. Keep ports for the worker and database private.

## Back up and restore

Back up PostgreSQL, `/srv/aeris/shared/private`, and `.env` including the original `APP_KEY` to a private off-server destination. Keep daily backups and a longer weekly history suited to your storage budget. Verify backups by restoring them to an isolated staging server. Include the model/version and dependency manifests so inference can be reproduced.

For a simple consistent backup, enter maintenance mode, stop the scheduler and worker, take a PostgreSQL custom-format dump and archive the private storage and configuration, then restart services and leave maintenance mode. Stopping inference can interrupt active jobs; they remain retryable after worker startup. Running a file archive while users can delete recordings risks a database/file mismatch.

Restore into a new database and private-storage directory while services are stopped. Restore the original key/environment, adjust domain/path credentials, migrate if needed, restart the worker and scheduler, and run the deployment checker. Verify recording playback and saved analysis history before replacing a production database. No backup/restore command has been run on a production server as part of this change.

## Later releases

Back up first. Install locked dependencies and build assets in the next release, reuse the environment/key and persistent storage, run migrations, then cache configuration with `php artisan optimize`. Restart the worker and scheduler so both load the updated code. Worker restarts interrupt active inference, so schedule updates when no analyses are running when possible. Rerun the deployment checker and staging smoke tests. Avoid reverting database migrations that would drop production data.

Framework references: [Laravel deployment](https://laravel.com/framework/docs/12.x/deployment), [scheduler operation](https://laravel.com/framework/docs/12.x/scheduling#running-the-scheduler), and [Sanctum token expiration](https://laravel.com/framework/docs/12.x/sanctum#token-expiration).
