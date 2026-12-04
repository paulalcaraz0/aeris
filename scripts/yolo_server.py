"""Private, bounded YOLO worker. Run beside Laravel, bound only to loopback."""

import argparse
import json
import math
import subprocess
import sys
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

ROOT = Path(__file__).resolve().parent
STORAGE = ROOT.parent / 'backend' / 'storage' / 'app' / 'private'
JOBS = STORAGE / 'yolo-jobs'
MODEL = ROOT.parent / 'yolov8n.pt'
TIMEOUT = 1800
RUNNING = threading.BoundedSemaphore(1)
CAPACITY = threading.BoundedSemaphore(4)


def write_json(path, value):
    temporary = path.with_suffix('.tmp')
    temporary.write_text(json.dumps(value), encoding='utf-8')
    for attempt in range(20):
        try:
            temporary.replace(path)
            return
        except PermissionError:
            # Windows can briefly lock a status file while an HTTP reader opens it.
            if attempt == 19:
                raise
            time.sleep(0.01)


def validate_request(data):
    if not isinstance(data, dict):
        raise ValueError('Expected a JSON object.')
    video = Path(data.get('video', '')).resolve()
    videos = (STORAGE / 'videos').resolve()
    if not video.is_relative_to(videos) or not video.is_file():
        raise ValueError('Recording must be an existing file in private video storage.')
    requested_model = data.get('model', str(MODEL))
    if requested_model != MODEL.name and Path(requested_model).resolve() != MODEL.resolve():
        raise ValueError('Only the configured worker model is allowed.')
    grid = data.get('grid_size', 8)
    rate = data.get('frame_sample_rate', 10)
    confidence = data.get('confidence_threshold', 0.35)
    if type(grid) is not int or grid != 8:
        raise ValueError('Grid size must be 8.')
    if type(rate) is not int or not 1 <= rate <= 120:
        raise ValueError('Frame sample rate must be between 1 and 120.')
    if type(confidence) not in (int, float) or not math.isfinite(confidence) or not 0 <= confidence <= 1:
        raise ValueError('Confidence threshold must be between 0 and 1.')
    return {'video': str(video), 'grid_size': grid, 'frame_sample_rate': rate, 'confidence_threshold': confidence}


def command_for(data):
    return [sys.executable, str(ROOT / 'analyze_video.py'), '--video', data['video'], '--model', str(MODEL), '--grid-size', str(data['grid_size']), '--frame-sample-rate', str(data['frame_sample_rate']), '--confidence-threshold', str(data['confidence_threshold'])]


def run_job(directory, data):
    try:
        with RUNNING:
            write_json(directory / 'status.json', {'status': 'processing', 'stage': 'Starting analysis', 'percent': None})
            with (directory / 'result.json').open('w', encoding='utf-8') as output, (directory / 'stderr.log').open('w', encoding='utf-8') as errors:
                subprocess.run(command_for(data) + ['--progress-file', str(directory / 'progress.json')], stdout=output, stderr=errors, check=True, timeout=TIMEOUT)
            payload = json.loads((directory / 'result.json').read_text(encoding='utf-8'))
            if not isinstance(payload, dict):
                raise ValueError('Invalid analysis result.')
            write_json(directory / 'status.json', {'status': 'completed', 'stage': 'Analysis complete', 'percent': 100})
    except Exception:
        write_json(directory / 'status.json', {'status': 'failed', 'stage': 'Analysis failed', 'percent': None, 'message': 'YOLO could not process this recording. Check the worker log, then retry.'})
    finally:
        CAPACITY.release()


def recover_interrupted_jobs():
    for status_file in JOBS.glob('*/status.json'):
        try:
            if json.loads(status_file.read_text(encoding='utf-8')).get('status') == 'processing':
                write_json(status_file, {'status': 'failed', 'percent': None, 'stage': 'Worker restarted', 'message': 'The YOLO worker restarted before processing finished. Retry this analysis.'})
        except (OSError, ValueError):
            write_json(status_file, {'status': 'failed', 'percent': None, 'stage': 'Invalid job', 'message': 'The job data is unavailable. Retry this analysis.'})


class Handler(BaseHTTPRequestHandler):
    def respond(self, code, payload):
        body = json.dumps(payload).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        if code == 429:
            self.send_header('Retry-After', '30')
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == '/health':
            ready = MODEL.is_file() and STORAGE.is_dir() and JOBS.is_dir()
            self.respond(200 if ready else 503, {'status': 'ok' if ready else 'unavailable'})
            return
        job_id = self.path.removeprefix('/jobs/')
        if not self.path.startswith('/jobs/') or not (len(job_id) == 32 and all(character in '0123456789abcdef' for character in job_id)):
            self.respond(404, {'message': 'Job not found'})
            return
        directory = JOBS / job_id
        if not (directory / 'status.json').exists():
            self.respond(404, {'message': 'Job not found; restart this analysis.'})
            return
        try:
            payload = json.loads((directory / 'status.json').read_text(encoding='utf-8'))
            if payload['status'] == 'processing' and (directory / 'progress.json').exists():
                payload.update(json.loads((directory / 'progress.json').read_text(encoding='utf-8')))
            if payload['status'] == 'completed':
                payload['result'] = json.loads((directory / 'result.json').read_text(encoding='utf-8'))
            self.respond(200, payload)
        except (OSError, ValueError, KeyError):
            self.respond(503, {'message': 'Job data is temporarily unavailable.'})

    def do_POST(self):
        if self.path not in ('/analyze', '/jobs'):
            self.respond(404, {'message': 'Endpoint not found'})
            return
        self.connection.settimeout(10)
        try:
            length = int(self.headers.get('Content-Length', '0'))
            if not 1 <= length <= 16384:
                self.respond(413, {'message': 'Request body must be at most 16 KiB.'})
                return
            data = validate_request(json.loads(self.rfile.read(length)))
        except (ValueError, TypeError, OSError):
            self.respond(422, {'message': 'Invalid recording or analysis parameters.'})
            return

        if self.path == '/jobs':
            if not CAPACITY.acquire(blocking=False):
                self.respond(429, {'message': 'Analysis queue is full. Retry shortly.'})
                return
            try:
                job_id = uuid.uuid4().hex
                directory = JOBS / job_id
                directory.mkdir(parents=True)
                write_json(directory / 'status.json', {'status': 'processing', 'stage': 'Queued for analysis', 'percent': None})
                threading.Thread(target=run_job, args=(directory, data), daemon=True).start()
            except Exception:
                CAPACITY.release()
                self.respond(503, {'message': 'Unable to start analysis.'})
                return
            self.respond(202, {'job_id': job_id, 'status': 'processing'})
            return

        # Legacy synchronous callers share the same inference capacity as background jobs.
        if not RUNNING.acquire(blocking=False):
            self.respond(429, {'message': 'Analysis worker is busy.'})
            return
        try:
            result = subprocess.run(command_for(data), capture_output=True, text=True, check=True, timeout=TIMEOUT)
            self.respond(200, json.loads(result.stdout))
        except Exception:
            self.respond(500, {'message': 'YOLO could not process this recording.'})
        finally:
            RUNNING.release()

    def log_message(self, *_):
        return


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--port', type=int, default=9100)
    parser.add_argument('--storage-root', type=Path, default=STORAGE)
    parser.add_argument('--model', type=Path, default=MODEL)
    parser.add_argument('--concurrency', type=int, default=1)
    parser.add_argument('--queue-size', type=int, default=3)
    parser.add_argument('--timeout', type=int, default=1800)
    args = parser.parse_args()
    if args.concurrency < 1 or args.queue_size < 0 or args.timeout < 1:
        parser.error('Concurrency and timeout must be positive; queue size cannot be negative.')
    STORAGE = args.storage_root.resolve()
    JOBS = STORAGE / 'yolo-jobs'
    MODEL = args.model.resolve()
    TIMEOUT = args.timeout
    if not MODEL.is_file():
        parser.error('Download the trusted YOLO model before starting the worker.')
    # Fail at startup if dependencies are missing instead of accepting jobs that cannot run.
    import cv2
    import ultralytics
    RUNNING = threading.BoundedSemaphore(args.concurrency)
    CAPACITY = threading.BoundedSemaphore(args.concurrency + args.queue_size)
    JOBS.mkdir(parents=True, exist_ok=True)
    recover_interrupted_jobs()
    print(f'YOLO worker listening on http://127.0.0.1:{args.port}', flush=True)
    ThreadingHTTPServer(('127.0.0.1', args.port), Handler).serve_forever()
