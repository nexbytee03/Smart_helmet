
import json
from pathlib import Path
from difflib import SequenceMatcher

BASE_DIR = Path(__file__).parent
INPUT = BASE_DIR / "clean_dhaka_facilities.json"
OUTPUT = BASE_DIR / "deduplicated_facilities.json"

with open(INPUT, encoding="utf-8") as f:
    facilities = json.load(f)

groups = []
used = set()

for i, facility in enumerate(facilities):
    if i in used:
        continue

    group = [facility]
    used.add(i)

    for j in range(i + 1, len(facilities)):
        if j in used:
            continue

        other = facilities[j]

        same_name = (
            SequenceMatcher(
                None,
                facility["name"].lower(),
                other["name"].lower()
            ).ratio() >= 0.88
        )

        # Also check geographical proximity.
        lat_diff = abs(
            facility["latitude"] - other["latitude"]
        )
        lon_diff = abs(
            facility["longitude"] - other["longitude"]
        )

        nearby = lat_diff < 0.001 and lon_diff < 0.001

        if same_name and nearby:
            group.append(other)
            used.add(j)

    groups.append(group)

# Keep one representative record per possible duplicate group.
result = []

for group in groups:
    result.append(group[0])

with open(OUTPUT, "w", encoding="utf-8") as f:
    json.dump(result, f, ensure_ascii=False, indent=2)

print("Original records:", len(facilities))
print("Remaining records:", len(result))
print("Possible duplicate records grouped:", len(facilities) - len(result))
print("Saved:", OUTPUT)
