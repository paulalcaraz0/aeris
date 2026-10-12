"""Run YOLOv8 inference on a pre-recorded video and return Laravel JSON."""

import argparse
import contextlib
import io
import json
import sys
import os
from collections import Counter, defaultdict
from pathlib import Path


def summarize_tracks(track_classes, minimum_observations=3):
    tracks = []
    for track_id, votes in sorted(track_classes.items()):
        observations = sum(votes.values())
        if observations < minimum_observations:
            continue
        vehicle_votes = {name: count for name, count in votes.items() if name != "person"}
        object_class = ("person" if votes.get("person", 0) >= sum(vehicle_votes.values())
                        else max(vehicle_votes, key=vehicle_votes.get))
        tracks.append({"track_id": track_id, "object_class": object_class,
                       "observations": observations})
    return tracks


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--video", required=True)
    parser.add_argument("--grid-size", type=int, default=8)
    parser.add_argument("--frame-sample-rate", type=int, default=10)
    parser.add_argument("--confidence-threshold", type=float, default=0.35)
    parser.add_argument("--model", default="yolov8n.pt")
    parser.add_argument("--progress-file")
    args = parser.parse_args()

    def report(stage, processed=0, total=0):
        if not args.progress_file:
            return
        target = Path(args.progress_file)
        temporary = target.with_suffix('.tmp')
        temporary.write_text(json.dumps({"stage": stage, "frames_processed": processed,
                                         "total_frames": total,
                                         "percent": min(99, int(processed / total * 100)) if total else None}), encoding="utf-8")
        os.replace(temporary, target)

    report("Loading detector")

    try:
        import cv2
        from ultralytics import YOLO
    except ImportError as error:
        print(f"Install OpenCV and Ultralytics before using python mode: {error}", file=sys.stderr)
        return 1

    traffic_classes = {"person", "bicycle", "car", "motorcycle", "bus", "truck"}
    detections = []
    track_classes = defaultdict(Counter)
    capture = cv2.VideoCapture(args.video)
    if not capture.isOpened():
        print(f"Unable to open video: {args.video}", file=sys.stderr)
        return 1

    total_frames = int(capture.get(cv2.CAP_PROP_FRAME_COUNT))
    fps = float(capture.get(cv2.CAP_PROP_FPS))
    width = int(capture.get(cv2.CAP_PROP_FRAME_WIDTH))
    height = int(capture.get(cv2.CAP_PROP_FRAME_HEIGHT))
    report("Loading detector", 0, total_frames)
    frame_number = 0
    processed_frames = 0
    model_output = io.StringIO()
    with contextlib.redirect_stdout(model_output):
        model = YOLO(args.model)
        while True:
            success, frame = capture.read()
            if not success:
                break
            sampled = frame_number % max(1, args.frame_sample_rate) == 0
            if sampled:
                processed_frames += 1
            # Track consecutive frames even when density observations are sampled.
            # Skipping frames here can split one moving vehicle into multiple IDs.
            results = model.track(source=frame, conf=min(0.1, args.confidence_threshold),
                                  tracker=str(Path(__file__).with_name("aeris_botsort.yaml")), persist=True, verbose=False,
                                  classes=[0, 1, 2, 3, 5, 7])
            result = results[0]
            names = result.names
            if result.boxes is not None:
                for box in result.boxes:
                    class_id = int(box.cls[0])
                    object_class = str(names[class_id])
                    if object_class not in traffic_classes:
                        continue
                    confidence = float(box.conf[0])
                    if confidence < args.confidence_threshold:
                        continue
                    track_id = int(box.id[0]) if box.id is not None else None
                    if track_id is not None:
                        track_classes[track_id][object_class] += 1
                    if not sampled:
                        continue
                    x1, y1, x2, y2 = [float(value) for value in box.xyxy[0].tolist()]
                    center_x = (x1 + x2) / 2 / max(1, frame.shape[1])
                    center_y = (y1 + y2) / 2 / max(1, frame.shape[0])
                    detections.append({
                        "object_class": object_class,
                        "track_id": track_id,
                        "confidence": round(confidence, 4),
                        "frame_number": frame_number,
                        "grid_row": min(args.grid_size - 1, max(0, int(center_y * args.grid_size))),
                        "grid_column": min(args.grid_size - 1, max(0, int(center_x * args.grid_size))),
                        "bounding_box": [round(x1, 2), round(y1, 2), round(x2, 2), round(y2, 2)],
                    })
            frame_number += 1
            if frame_number == 1 or frame_number % 10 == 0:
                report("Tracking objects", frame_number, total_frames)
    capture.release()
    report("Preparing results", frame_number, total_frames)

    print(json.dumps({
        "model_name": args.model,
        "total_frames_processed": processed_frames,
        "total_frames": total_frames,
        "video_metadata": {"fps": fps, "width": width, "height": height,
                           "duration_seconds": total_frames / fps if fps > 0 else None},
        "total_frames_tracked": frame_number,
        "tracking_method": "BoT-SORT",
        "minimum_track_observations": 3,
        "tracks": summarize_tracks(track_classes),
        "frame_sample_rate": args.frame_sample_rate,
        "detections": detections,
        "grid_size": args.grid_size,
        "confidence_threshold": args.confidence_threshold,
    }))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
