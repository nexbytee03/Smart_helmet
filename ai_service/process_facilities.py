
import json
from pathlib import Path

BASE_DIR = Path(__file__).parent
INPUT_FILE = BASE_DIR / "dhaka_facilities_osm.json"
OUTPUT_FILE = BASE_DIR / "dhaka_facilities.json"

with open(INPUT_FILE, encoding="utf-8") as f:
    data = json.load(f)

facilities = []

for feature in data.get("features", []):
    properties = feature.get("properties", {})
    geometry = feature.get("geometry") or {}

    name = properties.get("name") or properties.get("name:en")

    if not name:
        continue

    coordinates = geometry.get("coordinates")
    if not coordinates:
        continue

    geometry_type = geometry.get("type")

    if geometry_type == "Point":
        lon, lat = coordinates
    else:
        center = feature.get("center")
        if not center:
            continue
        lon = center["lon"]
        lat = center["lat"]

    amenity = properties.get("amenity")
    emergency = properties.get("emergency")

    if amenity not in ["hospital", "clinic", "fire_station"] \
       and emergency not in ["ambulance_station", "fire_service"]:
        continue

    facilities.append({
        "osm_id": feature.get("id"),
        "name": name,
        "latitude": lat,
        "longitude": lon,
        "facility_type": amenity or emergency,
        "address": ", ".join(filter(None, [
            properties.get("addr:housenumber"),
            properties.get("addr:street"),
            properties.get("addr:place"),
            properties.get("addr:suburb"),
            properties.get("addr:city")
        ])),
        "phone": properties.get("phone") or properties.get("contact:phone"),
        "source": "OpenStreetMap"
    })

# Remove duplicate records
unique = {item["osm_id"]: item for item in facilities}
facilities = list(unique.values())

with open(OUTPUT_FILE, "w", encoding="utf-8") as f:
    json.dump(facilities, f, ensure_ascii=False, indent=2)

print("Facilities extracted:", len(facilities))
print("Generated:", OUTPUT_FILE)
