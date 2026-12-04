# AERIS

AERIS is a web application for reviewing pedestrian and vehicle activity from recorded aerial footage. Users upload videos, view detection results and an 8 × 8 density grid, and revisit earlier analyses. Administrators manage users, monitoring areas, and density thresholds.

- [Local setup and API guide](docs/backend-api.md)
- [Deployment guide](deploy/README.md)

The Laravel application lives in `backend/`. The Python analysis worker and its dependency list live in `scripts/`.
