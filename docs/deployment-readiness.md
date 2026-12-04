# Deployment readiness review

Reviewed 11 October 2026. Verdict: suitable for preparing a staging deployment; not ready for public production as configured.

## Fixes implemented on 12 October 2026

The findings below are the original audit record. The application now separates demo seeding, provides private administrator creation and a deployment checker, reads all analysis settings from cached configuration, issues expiring tokens, limits and atomically claims analyses, enforces recording quotas and throttles, collects results through the scheduler, restricts and bounds the private worker, and safely prunes terminal worker artifacts. The frontend lockfile and pinned Python dependency set are included. Production environment, Nginx, PHP-FPM upload and systemd templates are in [`deploy/README.md`](../deploy/README.md).

Local verification after these changes: 71 Laravel tests passed with 560 assertions; seven Python tests passed, including HTTP queue capacity, serialized inference, restart recovery and request validation; dashboard script checks passed. `npm ci` and the production build passed. Isolated configuration and route caching passed, including custom worker URL, model, Python executable, script and timeout settings after removing their process environment overrides. A real-worker HTTP smoke test passed health, background submission, inference and result retrieval using a generated ten-frame video. Python package compatibility and PHP formatting checks passed. The local SQLite database was backed up in private `deployment-backups` storage and the additive processing-start migration was applied.

Remaining launch work requires the chosen server: configure the real domain/database/key and existing account passwords, enable HTTPS and the services, verify PostgreSQL/concurrent requests/real footage/capacity, and test off-server backups and restores. Local development `.env` credentials and existing accounts are retained. This is prepared for staging, not a claim that a production deployment has been verified.

## Verified

| Check | Result |
| --- | --- |
| Laravel test suite | 53 tests passed, 477 assertions |
| Python tracking unit tests | 3 passed |
| Dashboard JavaScript checks | Passed signed-out, empty, populated and expired-session cases using the existing script harness |
| Production asset build | Passed after installing missing frontend dependencies |
| Composer manifest | Valid |
| PHP production package requirements | Passed on this machine |
| PHP security audit | No advisories reported for locked dependencies |
| npm installation audit | No vulnerabilities reported for dependencies resolved during this review |
| Real YOLO CLI smoke test | Processed a generated one-second, 10-frame blank video; valid JSON, 10 tracked frames, 2 sampled frames, no false detections |
| Configuration caching | Successfully created an isolated cache; confirmed that the configured Python executable is lost when read through runtime env() |

These checks establish local functionality, not production server readiness or detection accuracy. The Laravel tests use in-memory SQLite and mocked worker responses. The generated YOLO video checks the inference pipeline, not accuracy on campus footage. No live production domain, HTTPS endpoint, PostgreSQL instance, capacity benchmark, browser visual suite, backup restore or Linux deployment was tested. Neither the local website nor worker was listening on the usual ports when checked.

## Fix before a public launch

### 1. Remove predictable production accounts

`backend/database/seeders/DatabaseSeeder.php:21` creates `admin@example.com` with the password `password`, and also creates a demo user. Because it uses `updateOrCreate`, rerunning it can reset those accounts to the known password. The setup documentation instructs users to seed the database.

Separate demo accounts from production seeding. Provision the first administrator with a unique secret and remove or secure any demo accounts on the deployment database.

### 2. Make analysis settings work with cached configuration

`backend/app/Services/VideoAnalysisService.php:76`, `:121`, `:126` and `:151` read worker URL, model, Python executable, script and timeout with `env()` during requests. Only the model and mode are currently defined in `config/services.php`.

The isolated cache probe preserved `services.ai.mode=python-http` but changed the runtime Python executable from the configured path to the fallback `python`. Other runtime env() settings similarly fall back unless supplied as operating-system environment variables. Put all processor settings into a Laravel configuration file and use `config()` in application code. Test a custom worker URL/model with configuration cached.

Laravel documents this behavior in its [deployment guide](https://laravel.com/framework/docs/12.x/deployment#caching-configuration).

### 3. Prepare an explicit production environment

The local environment currently uses `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://localhost`, SQLite, and a Windows Python path referring to a differently named project directory. These are local settings, not evidence of an exposed production server, but they must not be copied unchanged.

Use production mode, disable debug output, set the HTTPS domain, provision a stable application key and database credentials, and configure secure cookies and trusted proxies as appropriate to the server. Use an absolute Linux Python/model path if deploying on Linux. The example environment defaults to demo inference; select `python-http` explicitly for real analysis.

### 4. Finalize jobs without requiring a browser to stay open

`VideoAnalysisService.php:88` collects completed results only when the progress endpoint is requested. The worker writes result files but does not update the Laravel database. Closing the page or switching away can leave a finished analysis marked processing until progress polling resumes.

Add a server-side queue job or scheduled collector that saves completion and failure states independently of browser polling, including recovery after worker restarts.

### 5. Limit resource use

`scripts/yolo_server.py:74` starts a new thread and Python inference subprocess for every job without a concurrency bound. `backend/routes/api.php` has no configured route throttle; login alone has a controller-level limit. Uploads allow 500 MB per file without an account storage quota. Concurrent analysis requests can also pass the non-atomic processing check before either request changes the status.

Use a bounded queue, initially one inference job at a time, atomically claim each recording, throttle registration/uploads/analysis, and enforce storage and retention limits. Monitor worker memory, disk space and job duration. Keep the worker bound to loopback; it has no API authentication and accepts local file/model paths.

### 6. Make dependencies reproducible

The repository tracks `composer.lock` but no frontend package lock. The first build failed because Vite was not installed. Installing dependencies resolved the failure and the build passed. The audit install deliberately used `--package-lock=false --ignore-scripts`, leaving package manifests unchanged.

Generate and commit a frontend lockfile, use `npm ci` in deployment, and build assets. Pin or lock a validated Python dependency set. The current local OpenCV is 5.0.0, while `scripts/requirements-yolo.txt` specifies `<5`, so a fresh installation would differ from the tested environment.

### 7. Validate server operations and token lifetime

`config/sanctum.php:53` sets no token expiration, and API tokens can persist in browser storage when Remember Me is selected. Choose a finite lifetime and verify expiry and revocation behavior. Existing suspension/password-change tests demonstrate token revocation through supported account-management flows.

Configure process supervision, persistent recording/job storage, database and recording backups, a restore procedure, HTTPS, upload limits and monitoring before launch. Serving only `backend/public` prevents exposing application configuration. The current 500 MB upload allowance also requires matching PHP and web-server request limits.

## Hosting recommendation

A single Linux VPS is a practical fit for the current architecture. Laravel sends local absolute video paths to a loopback Python worker, so placing both services on the same server avoids rewriting the storage contract. A [DigitalOcean Droplet](https://docs.digitalocean.com/products/droplets/) is one suitable option; its documentation describes Droplets as Linux virtual machines.

Use Ubuntu LTS, Nginx, PHP-FPM, a Python virtual environment, PostgreSQL or a deliberately chosen persistent SQLite database for a small single-server demo, and systemd or Supervisor for background processes. Keep uploads and job files on persistent storage. The worker remains private on port 9100.

For an initial small pilot, budget around 4 vCPU and 8 GB RAM as a starting estimate, then benchmark representative videos with one concurrent inference job before selecting a permanent plan. This is an estimate, not a measured minimum or throughput guarantee. Sustained inference may need dedicated CPU capacity or a GPU. Ordinary shared hosting must explicitly support long-running Python processes and the required ML dependencies to work with this design.

## Staging acceptance checklist

- Complete the fixes above and rerun backend, frontend and Python checks.
- Install locked dependencies and provision the database on the target Linux server.
- Run migrations without demo account seeding; create a secure administrator.
- Configure HTTPS, the public document root, writable application directories, upload limits, persistent storage and supervised services.
- Cache configuration/routes/views after fixing runtime env() reads.
- Test registration, login, user/admin permissions, real video upload, playback, analysis, failure/retry and deletion on the staging domain.
- Confirm analysis completes after closing the browser, and interrupted jobs recover after restarting the worker.
- Test the actual production database engine, concurrent requests, representative video duration and maximum supported file size.
- Verify secure cookie behavior behind the proxy, database and recording backup restoration, and worker/disk alerts. Laravel's `/up` route alone does not demonstrate worker readiness.
- Release publicly after these checks pass.
