
import json
from pathlib import Path

BASE_DIR = Path(__file__).parent

with open(BASE_DIR / "dhaka_facilities.json", encoding="utf-8") as f:
    facilities = json.load(f)

cleaned = []
seen = set()

for item in facilities:
    name = item.get("name", "").strip()
    lat = item.get("latitude")
    lon = item.get("longitude")
    facility_type = item.get("facility_type")

    if not name or lat is None or lon is None:
        continue

    # Remove duplicate records with the same OSM ID
    osm_id = item.get("osm_id")
    if osm_id in seen:
        continue
    seen.add(osm_id)

    if facility_type == "hospital":
        category = "hospital"
    elif facility_type == "clinic":
        category = "clinic"
    elif facility_type == "fire_station":
        category = "fire_station"
    else:
        category = "other"

    item["category"] = category
    item["verification_status"] = "unverified_osm"
    cleaned.append(item)

output = BASE_DIR / "clean_dhaka_facilities.json"

with open(output, "w", encoding="utf-8") as f:
    json.dump(cleaned, f, ensure_ascii=False, indent=2)

print("Original records:", len(facilities))
print("Cleaned records:", len(cleaned))
print("Saved:", output)
