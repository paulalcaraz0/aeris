# Aerial Traffic Density Monitoring Backend

This folder contains the Laravel/PostgreSQL backend for the CS413 system. It is API-only; the frontend team can consume the JSON endpoints independently.

## Setup

1. Copy `backend/.env.example` to `backend/.env`.
2. Create a PostgreSQL database named `traffic_monitoring` and set the database credentials.
3. Run `php artisan key:generate` and `php artisan migrate --seed` from `backend`. Create an administrator with `php artisan aeris:create-admin`; for local sample accounts only, explicitly run `php artisan db:seed --class=DemoUserSeeder`.
4. Start the YOLO worker in a second terminal with `backend/.venv-yolo/Scripts/python.exe scripts/yolo_server.py` when using `AI_PROCESSOR_MODE=python-http`.
5. Start the API with `php artisan serve`.

Demo accounts after explicitly running the local-only `DemoUserSeeder`:

- Admin: `admin@example.com` / `password`
- User: `user@example.com` / `password`

The default `AI_PROCESSOR_MODE=demo` creates deterministic sample detections and is disabled in production. For real Windows inference, run `python scripts/yolo_server.py` in a second terminal and set `AI_PROCESSOR_MODE=python-http`. The worker uses the trusted local `yolov8n.pt` model already in this repository. Start `php artisan schedule:work` from `backend` to collect background results when the browser is closed. See [`deploy/README.md`](../deploy/README.md) for production configuration, quotas and supervised services. The Python contract is implemented in `scripts/analyze_video.py`; it samples frames, detects people and common vehicle classes, and maps each bounding-box center to the 8x8 grid.

## Troubleshooting local analysis

`Failed to connect to 127.0.0.1 port 9100` means Laravel cannot reach the local YOLO worker. From the repository root, start it in a separate PowerShell terminal and keep that terminal running:

```powershell
& .\backend\.venv-yolo\Scripts\python.exe -u .\scripts\yolo_server.py
```

Then open **Analyses**, select the failed upload, and choose **Retry analysis**. A connection failure keeps the recording; removing the record deletes the recording and its results. If the record was removed, upload the video again with **New Analysis** and choose **Run analysis**.

Student and employee dashboards show their own uploads. Admin dashboards show all workspace uploads. An account with no completed analyses has empty charts until its footage is successfully processed. The **Total Users** card is a separate workspace-wide account count.

## Authentication

`POST /api/register` creates a user account. `POST /api/login` returns a Sanctum bearer token. Send it on protected requests as `Authorization: Bearer <token>`.

## User endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/register` | Register a user |
| POST | `/api/login` | Log in and receive a token |
| GET | `/api/me` | Get the current user |
| POST | `/api/logout` | Revoke the current token |
| GET | `/api/videos` | List owned uploads; admins see all |
| POST | `/api/videos` | Upload an MP4/MOV/AVI/MKV/WEBM video |
| GET | `/api/videos/{id}` | View upload and analysis data |
| POST | `/api/videos/{id}/analyze` | Run YOLOv8/demonstration analysis |
| GET | `/api/videos/{id}/progress` | Get processing stage, frame counts, and completion percentage |
| GET | `/api/dashboard/summary` | Get upload and density totals |

Upload fields are `video`, optional `monitoring_area_id`, `frame_sample_rate`, and `confidence_threshold`.

In `python-http` mode, starting analysis returns HTTP 202 immediately. The Python worker runs a background job while the dashboard polls progress every two seconds. Percentages use frames processed / video frame count, capped at 99% until the result is ready and saved to the database. If frame count is unknown, the progress bar stays indeterminate. Counts and classifications appear after completion. Refreshing the page resumes progress monitoring; completed worker results remain available until Laravel collects them. Restarting the worker marks interrupted background jobs as failed so their recordings can be retried.

After updating `scripts/yolo_server.py`, restart the worker to load its background-job endpoints. The legacy synchronous `/analyze` endpoint remains available for CLI callers.

## Admin endpoints

All admin routes require `role=admin`:

- `GET /api/admin/users`, `PATCH /api/admin/users/{id}/role`, and `DELETE /api/admin/users/{id}`
- `apiResource /api/admin/monitoring-areas` for campus locations
- `apiResource /api/admin/density-thresholds` for Low/Medium/High rules

Thresholds may be global (`monitoring_area_id=null`) or specific to one monitoring area. Area-specific thresholds take precedence.

## Processing flow

1. A user uploads a pre-recorded elevated/aerial video.
2. Laravel stores the file and records the processing parameters.
3. The analysis service invokes either the demo processor or `scripts/analyze_video.py`.
4. BoT-SORT follows consecutive frames with persistent IDs and compensates camera movement. A track must have at least three observations meeting the requested confidence threshold before counting once per clip. Class votes across its observations assign it to one category, so a track cannot count as both a pedestrian and vehicle. Low-confidence observations help reconnect tracks but are excluded from the exported detections and counts.
5. Density observations are saved every `frame_sample_rate` frames and assigned to an 8x8 grid. Tracking runs on every frame regardless of this sampling setting.
6. Each cell is classified as Low, Medium, or High using admin-managed thresholds.
7. Laravel stores the overall result, grid cells, and individual detections for later viewing.

Install the YOLO dependencies using `scripts/requirements-yolo.txt` in the worker's Python environment. Tracking needs `lap` in addition to Ultralytics and OpenCV.

Results created before tracking was added have null unique counts. Reprocess those recordings to populate the new counts; detection totals are never substituted for unique counts. Demo mode also leaves unique counts unavailable because it does not track actual video. CSV exports distinguish unique tracks from repeated detections.

Unique counts are estimates based on tracker IDs. Occlusion, camera movement, missed detections, or ID changes can split one physical object across multiple tracks. These counts represent objects observed anywhere in the clip, not vehicles crossing a counting line.

The backend intentionally does not implement live CCTV, streaming, custom model training, facial/license-plate identification, line-crossing counts, or traffic prediction.
## User New Analysis workspace

The user dashboard has four API-backed stages: Upload footage, Processing, Results, and Analysis details. The reference artwork supplies decoration only; recordings, profile information, progress, tracks, and density values come from authenticated requests.

`POST /api/videos` also accepts optional `title` (200 characters), `recording_date` (`Y-m-d`), `recording_time` (`H:i`), `notes` (2,000 characters), and browser-reported `duration_seconds`, `width`, and `height`. These are saved in `recording_metadata`. Worker-produced media information takes precedence in completed records.

`GET /api/user-dashboard/analyses/{id}?frame=N` returns the selected sampled frame, its 64 classified cells, saved detections with bounding boxes and track IDs, and `previous_frame` / `next_frame`. Frames must be nonnegative, within the analyzed sample range, and divisible by the recording's sample rate. The default frame has the most saved detections. Empty sampled frames return zero detections and 64 empty cells. Ownership is enforced before returning recording or detection information.

Unique pedestrian and vehicle counts cover the clip. The displayed density is the most frequent cell classification in the selected frame; it is separate from the stored clip-wide density. Confidence scores and boxes are stored model outputs. Unavailable tracking counts or media properties are displayed as unavailable, without sample replacements.

Upload progress uses actual bytes transferred. Processing polls the worker every three seconds while this workspace is active, showing indeterminate progress when the worker has no percentage. Failed recordings are retained and can be retried. MP4, MOV, AVI, MKV, and WebM uploads up to 500 MB are supported; browser decoding support determines whether a local video preview can play.

Validation:

- Run `php artisan test --filter="UserAnalysisTest|UserDashboardTest|DashboardTest|AdminDashboardAccessTest"` from `backend`.
- With the app running locally, run `node backend/tests/Frontend/user-analysis.cjs <path-to-playwright-core>` from the repository root. Set `AERIS_TEST_URL` to override `http://127.0.0.1:8000`.
- The browser checks use isolated API fixtures and a generated recording, covering upload, progress, results, details, zero-detection frames, responsive layout, and retry. The `docs/user-analysis-*.png` screenshots show this test recording; fixtures are never loaded by the application.
## User Analysis History

The user history view reuses the local Orbitron and Poppins fonts and the dashboard's decorative assets. It displays personal totals, completed records, processing records, and uploads awaiting analysis. These statistics cover the current user's whole account; the table count reflects the active filters.

`GET /api/user-dashboard/analyses` returns 12 records per page, newest upload first, with personal statistics. Its optional filters are `search` (ID, title, filename, or monitoring area), `status`, `area_id`, `date`, `date_from`, `date_to`, `date_range` (`all`, `today`, `last7`, `last30`), and `density` (`Low`, `Medium`, `High`). Dates filter upload dates. Density filtering uses the most frequent classification across the same peak sampled frame displayed by the user's Results screen, before pagination. Queued, processing, and failed records do not expose final density or stale tracking counts.

Completed rows open Results or Analysis Details directly. Queued rows open the saved upload's start screen, processing rows show worker progress, and failed rows show the error and retry action. Search supports Ctrl/Cmd+K. Reset clears table filters and the header's date and area filters. Export Summary includes account totals, matching count, filter parameters, and the visible page of records, labeled with its page number.

Validation: `UserHistoryTest` checks ownership, pagination, search, date and status filters, selected-frame density filtering, and pending-result handling. With the local app running, `node backend/tests/Frontend/user-history.cjs <path-to-playwright-core>` checks the full history UI, actual font loading, responsive layout, filtering, pagination, record actions, CSV download, and empty/error states. The history screenshots in `docs` use isolated test fixtures rather than production records.

### User Settings

The user workspace Settings screen uses the signed-in account; profile details, monitoring areas, photos, preferences and configured system information come from authenticated APIs.

- `GET /api/user-dashboard/settings`: account, private-photo availability, personal preferences and system configuration. No density threshold administration controls.
- `PATCH /api/user-dashboard/settings`: save `name`, `email`, and `preferences` together. Preferences include `default_area_id` (active area or null), `date_range` (`all`, `today`, `7`, `30`), `compact_rows`, `show_grid`, and `reduced_motion`. Changing email also requires `current_password` and clears email verification. Validation failures save neither profile nor preferences.
- `POST /api/user-dashboard/settings/password`: current password, new password and confirmation; revokes other access tokens while retaining the current session.
- `POST /api/user-dashboard/settings/photo` and `GET /api/user-dashboard/settings/photo`: validated JPG/PNG upload up to 2 MB and authenticated private photo retrieval.
- `POST /api/user-dashboard/settings/deactivate`: requires current password; suspends the account and revokes sessions while retaining recordings. The last active administrator remains protected.

Dashboard defaults apply on the next page load; display preferences apply immediately after saving. Users can override date/area filters without changing their saved defaults. Account deactivation has a separate password confirmation dialog.

Validation: `php artisan test --filter="UserSettingsTest|AdminSettingsTest|UserHistoryTest|UserAnalysisTest|UserDashboardTest"`. Browser validation: `node tests/Frontend/user-settings.cjs <path-to-playwright-core>` with the Laravel development server running. Browser fixtures are isolated and do not modify real accounts. Preview artifacts: `docs/user-settings.png` and `docs/user-settings-mobile.png`.
