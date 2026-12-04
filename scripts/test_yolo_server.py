import json
import tempfile
import threading
import time
import unittest
from http.client import HTTPConnection
from http.server import ThreadingHTTPServer
from pathlib import Path
from unittest.mock import patch

import yolo_server as worker


class WorkerDeploymentTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.storage = Path(self.temporary.name)
        (self.storage / 'videos').mkdir()
        self.video = self.storage / 'videos' / 'recording.mp4'
        self.video.write_bytes(b'test recording')
        self.model = self.storage / 'trusted.pt'
        self.model.write_bytes(b'test model')
        self.jobs = self.storage / 'yolo-jobs'
        self.jobs.mkdir()
        self.settings = patch.multiple(worker, STORAGE=self.storage, JOBS=self.jobs, MODEL=self.model,
                                       RUNNING=threading.BoundedSemaphore(1), CAPACITY=threading.BoundedSemaphore(2))
        self.settings.start()
        self.server = ThreadingHTTPServer(('127.0.0.1', 0), worker.Handler)
        self.server_thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.server_thread.start()
        self.gate = threading.Event()

    def tearDown(self):
        self.gate.set()
        self.wait_for(lambda: all(json.loads(p.read_text())['status'] != 'processing' for p in self.jobs.glob('*/status.json')))
        self.server.shutdown()
        self.server.server_close()
        self.server_thread.join(timeout=2)
        self.settings.stop()
        self.temporary.cleanup()

    def request(self, method, path, data=None, raw=None):
        connection = HTTPConnection('127.0.0.1', self.server.server_port, timeout=3)
        body = raw if raw is not None else json.dumps(data).encode() if data is not None else None
        connection.request(method, path, body=body, headers={'Content-Type': 'application/json'})
        response = connection.getresponse()
        status, payload = response.status, json.loads(response.read())
        connection.close()
        return status, payload

    def wait_for(self, condition):
        deadline = time.monotonic() + 5
        while time.monotonic() < deadline:
            if condition():
                return
            time.sleep(0.01)
        self.fail('Worker did not reach the expected state.')

    def test_queue_is_bounded_and_inference_is_serialized(self):
        counts = {'running': 0, 'peak': 0}
        lock = threading.Lock()
        started = threading.Event()

        def inference(command, stdout, **kwargs):
            with lock:
                counts['running'] += 1
                counts['peak'] = max(counts['peak'], counts['running'])
            started.set()
            self.gate.wait(timeout=3)
            stdout.write(json.dumps({'detections': [], 'total_frames_processed': 1}))
            with lock:
                counts['running'] -= 1

        with patch.object(worker.subprocess, 'run', side_effect=inference) as process:
            data = {'video': str(self.video), 'model': self.model.name}
            status, first = self.request('POST', '/jobs', data)
            self.assertEqual(status, 202)
            self.assertTrue(started.wait(timeout=2))
            status, second = self.request('POST', '/jobs', data)
            self.assertEqual(status, 202)
            self.assertEqual(self.request('POST', '/jobs', data)[0], 429)
            self.assertEqual(self.request('POST', '/analyze', data)[0], 429)
            self.assertEqual(self.request('GET', '/jobs/' + second['job_id'])[1]['stage'], 'Queued for analysis')
            self.gate.set()
            self.wait_for(lambda: self.request('GET', '/jobs/' + second['job_id'])[1]['status'] == 'completed')
            self.assertEqual(self.request('GET', '/jobs/' + first['job_id'])[1]['result']['detections'], [])
            self.assertEqual(process.call_count, 2)
            self.assertEqual(counts['peak'], 1)
            # Terminal jobs release the capacity for another submission.
            self.assertEqual(self.request('POST', '/jobs', data)[0], 202)
            self.wait_for(lambda: process.call_count == 3 and all(json.loads(p.read_text())['status'] == 'completed' for p in self.jobs.glob('*/status.json')))

    def test_paths_models_parameters_and_body_size_are_restricted(self):
        outside = self.storage / 'private-passwords.txt'
        outside.write_text('private')
        cases = [
            {'video': str(outside)},
            {'video': str(self.video), 'model': 'untrusted.pt'},
            {'video': str(self.video), 'frame_sample_rate': 0},
            {'video': str(self.video), 'confidence_threshold': float('nan')},
            {'video': str(self.video), 'grid_size': 9},
        ]
        with patch.object(worker.subprocess, 'run') as process:
            for data in cases:
                self.assertEqual(self.request('POST', '/jobs', data)[0], 422)
            self.assertEqual(self.request('POST', '/jobs', raw=b'{bad json')[0], 422)
            self.assertEqual(self.request('POST', '/jobs', raw=b' ' * 17000)[0], 413)
            self.assertEqual(self.request('GET', '/jobs/../../secrets')[0], 404)
            process.assert_not_called()

    def test_health_and_restart_recovery(self):
        self.assertEqual(self.request('GET', '/health'), (200, {'status': 'ok'}))
        self.model.unlink()
        self.assertEqual(self.request('GET', '/health')[0], 503)
        directory = self.jobs / ('a' * 32)
        directory.mkdir()
        worker.write_json(directory / 'status.json', {'status': 'processing'})
        worker.recover_interrupted_jobs()
        self.assertEqual(json.loads((directory / 'status.json').read_text())['status'], 'failed')

    def test_inference_failure_releases_capacity_and_preserves_recording(self):
        with patch.object(worker.subprocess, 'run', side_effect=RuntimeError('simulated failure')):
            status, job = self.request('POST', '/jobs', {'video': str(self.video)})
            self.assertEqual(status, 202)
            self.wait_for(lambda: self.request('GET', '/jobs/' + job['job_id'])[1]['status'] == 'failed')
            self.assertTrue(self.video.exists())
            self.assertEqual(self.request('POST', '/jobs', {'video': str(self.video)})[0], 202)
            self.wait_for(lambda: all(json.loads(p.read_text())['status'] == 'failed' for p in self.jobs.glob('*/status.json')))


if __name__ == '__main__':
    unittest.main()
