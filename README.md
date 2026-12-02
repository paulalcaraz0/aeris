<p align="center">
  <img src="backend/public/images/landing/aeris-logo.png" alt="AERIS logo" width="214">
</p>

<h1 align="center">AERIS</h1>

<p align="center"><strong>Aerial Recognition and Spatial Intelligence System</strong><br>Campus movement analysis from recorded aerial footage</p>

<p align="center">
  <a href="backend/composer.json"><img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&amp;logoColor=white" alt="Laravel 12"></a>
  <a href="backend/composer.json"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&amp;logoColor=white" alt="PHP 8.2 or later"></a>
  <a href="backend/.env.example"><img src="https://img.shields.io/badge/Database-PostgreSQL-4169E1?logo=postgresql&amp;logoColor=white" alt="PostgreSQL"></a>
  <a href="scripts/requirements-yolo.txt"><img src="https://img.shields.io/badge/Python-3.11-3776AB?logo=python&amp;logoColor=white" alt="Python 3.11"></a>
  <a href="deploy/README.md"><img src="https://img.shields.io/badge/Guide-Deployment-353535" alt="Deployment guide"></a>
</p>

<p align="center">
  <img src="backend/public/images/landing/aeris-preview.jpg" alt="AERIS landing page from the product demo" width="900">
</p>

[Overview](#overview) · [Core experience](#core-experience) · [Technology](#technology) · [Local installation](#local-installation) · [Deployment](#deployment) · [Development timeline](#development-timeline)

## Overview

Reviewing a campus recording by hand can take repeated passes to count pedestrians and vehicles and compare movement across different parts of the scene. AERIS helps organize that review by putting counts, frame detections, and spatial density summaries in one workspace.

## Core experience

| Role | Workflow |
| --- | --- |
| User | Sign in, open **New Analysis**, select the recording date and monitoring area, then upload the video. Open the completed results or revisit the recording through **Analysis History**. |
| Administrator | Review workspace activity in **Analyses**, manage **Monitoring areas** and **User management**, and configure density classifications under **Density Threshold**. |

## Reading the results

With the Python worker enabled, AERIS detects pedestrians and vehicles, tracks them across the recording, and maps detections from sampled frames to an 8 × 8 grid. Clip totals count unique tracks when tracking data is available. Grid values count detections in the selected frame, and the configured thresholds classify activity as low, medium, or high.

## Access and storage

Users can review their own uploads and results. Administrators can review analyses across the workspace and manage the settings used for density classification. Uploaded recordings are stored privately and delivered through authorized application routes.

## Technology

| Layer | Technology |
| --- | --- |
| Web application | Laravel, Blade, JavaScript, and CSS |
| Authentication | Laravel Sanctum and role-based access |
| Database | PostgreSQL for the documented setup |
| Video analysis | Python, OpenCV, YOLOv8, and BoT-SORT |

## Local installation

### Requirements

PHP 8.2 or later with the PostgreSQL PDO extension, Composer, Node.js with npm, and PostgreSQL. Real video analysis also requires Python 3.11.

### Setup

Create an empty PostgreSQL database named `traffic_monitoring`. From the repository root, run the following in PowerShell.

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

Open the URL printed by Artisan, typically `http://127.0.0.1:8000`.

### Administrator configuration

For a local admin account, run `php artisan aeris:create-admin` in a second terminal from `backend/`. The optional `php artisan db:seed --class=DemoUserSeeder` command creates sample user and admin accounts in local or testing environments.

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

## Deployment

The [deployment guide](deploy/README.md) covers PostgreSQL, private video storage, Nginx, and the services for the Python worker and Laravel scheduler.

## Development timeline

This public repository is a clean snapshot of an existing course project. The dates below come from the original development history.

| Date | Milestone |
| --- | --- |
| September 22, 2026 | Built the initial backend and integrated YOLOv8 for aerial video analysis. |
| September 28–October 4, 2026 | Built the public landing page and the sign-in and registration screens. |
| October 7–9, 2026 | Added analysis monitoring, background processing progress, separate pedestrian and vehicle track counts, and the user dashboard. |
| October 11–13, 2026 | Connected uploads, results, and analysis history to the API, added user settings, and prepared the app for deployment. |
| December 2, 2026 | Completed the landing page feature cards. |

## Acknowledgments

**Project team**

| Member | Role |
| --- | --- |
| [Paul C. Alcaraz](https://github.com/paulalcaraz0) | Project Lead / Full-stack Developer |
| [Anthonina Dhapniella C. Vael](https://github.com/andavael) | UI/UX Designer / Frontend Developer |
| [Sophia Loureine M. Bulanadi](https://github.com/loreyn-loreyn) | Backend Developer |

**Course facilitator**

Thank you to John Andrei Barican for guiding the team throughout the course.
