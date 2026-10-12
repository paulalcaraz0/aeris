import unittest
from collections import Counter

from analyze_video import summarize_tracks


class TrackingCountsTest(unittest.TestCase):
    def test_repeated_vehicle_observations_count_one_track_despite_class_flicker(self):
        tracks = summarize_tracks({7: Counter(car=4, truck=2, person=1)})
        self.assertEqual(tracks, [{"track_id": 7, "object_class": "car", "observations": 7}])

    def test_one_track_cannot_count_as_both_person_and_vehicle(self):
        tracks = summarize_tracks({9: Counter(person=5, car=3), 10: Counter(person=1, car=2, bus=2)})
        self.assertEqual([track["object_class"] for track in tracks], ["person", "car"])

    def test_brief_noise_is_excluded_and_no_objects_is_an_empty_success(self):
        self.assertEqual(summarize_tracks({1: Counter(car=1), 2: Counter(person=2)}), [])
        self.assertEqual(summarize_tracks({}), [])


if __name__ == "__main__":
    unittest.main()
