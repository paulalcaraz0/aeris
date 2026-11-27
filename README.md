# AERIS

**Aerial Recognition and Spatial Intelligence System**

AERIS analyzes recorded aerial footage to help users review pedestrian and vehicle activity across campus zones. It combines a Laravel web application with a Python worker for video analysis.

[Workflows](#workflows) · [Local setup](#local-setup) · [Real video analysis](#real-video-analysis) · [Repository layout](#repository-layout)

## Workflows

| Role | Workflow |
| --- | --- |
| User | Sign in, open **New Analysis**, select the recording date and monitoring area, then upload the video. Open the completed results or revisit the recording through **Analysis History**. |
| Administrator | Review workspace activity in **Analyses**, manage **Monitoring areas** and **User management**, and configure density classifications under **Density Threshold**. |

With the Python worker enabled, AERIS detects pedestrians and vehicles, tracks them across the recording, and maps detections from sampled frames to an 8 × 8 grid. Clip totals count unique tracks when tracking data is available. Grid values count detections in the selected frame, and the configured thresholds classify activity as low, medium, or high.

## Local setup

Install PHP 8.2 or later with the PostgreSQL PDO extension, Composer, Node.js with npm, and PostgreSQL. Create an empty PostgreSQL database named `traffic_monitoring`. From the repository root:

```powershell
cd backend
composer install
Copy-Item .env.example .env
```

Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `backend/.env`. From `backend/`, run:

```powershell
php artisan key:generate
php artisan migrate --seed
npm ci
npm run build
php artisan serve
```

Open the URL printed by Artisan, typically `http://127.0.0.1:8000`. For a local admin account, run `php artisan aeris:create-admin` in a second terminal from `backend/`. The optional `php artisan db:seed --class=DemoUserSeeder` command creates sample user and admin accounts in local or testing environments.

The example configuration uses `AI_PROCESSOR_MODE=demo` for sample results. Enable the Python worker to process actual recordings.

## Real video analysis

Install Python 3.11 and run these commands from the repository root in PowerShell:

```powershell
py -3.11 -m venv backend/.venv-yolo
& .\backend\.venv-yolo\Scripts\python.exe -m pip install -r scripts/requirements-yolo.txt
& .\backend\.venv-yolo\Scripts\python.exe -u .\scripts\yolo_server.py
```

Keep the worker running at `127.0.0.1:9100`. Set `AI_PROCESSOR_MODE=python-http` in `backend/.env`, then restart Artisan. Run `php artisan schedule:work` in a separate terminal from `backend/` to collect completed background jobs even when the results page is closed.

## Repository layout

| Path | Contents |
| --- | --- |
| [`backend/`](backend/) | Laravel routes, API, browser views, database migrations, and tests |
| [`scripts/`](scripts/) | Python worker, detection and tracking pipeline, and dependency list |
| [`deploy/`](deploy/) | Linux deployment guide and configuration templates |

For server setup, see the [deployment guide](deploy/README.md).
