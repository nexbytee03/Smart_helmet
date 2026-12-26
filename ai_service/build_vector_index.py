"""Build a Gemini embedding vector index for emergency service records."""
import hashlib
import json
import os
import re
import socket
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
MODEL = os.environ.get("HELMET_GEMINI_EMBEDDING_MODEL", "gemini-embedding-001")
DIMENSIONS = 768
API_URL = f"https://generativelanguage.googleapis.com/v1beta/models/{MODEL}:batchEmbedContents"


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8"))


def api_key():
    key = os.environ.get("HELMET_GEMINI_API_KEY", "").strip()
    if not key:
        local = ROOT / "config" / "local.php"
        if local.exists():
            import re
            match = re.search(r"['\"]gemini_api_key['\"]\s*=>\s*(['\"])(.*?)\1", local.read_text(encoding="utf-8"))
            key = match.group(2).strip() if match else ""
    if not key:
        raise SystemExit("Gemini API key is missing. Add it to config/local.php or set HELMET_GEMINI_API_KEY.")
    return key


def make_documents():
    facilities_path = ROOT / "ai_service" / "deduplicated_facilities.json"
    directory_path = ROOT / "ai_service" / "dhaka_emergency_services.json"
    facilities = read_json(facilities_path)
    directory = read_json(directory_path)
    docs = []
    for row in facilities:
        category = str(row.get("category", "")).lower()
        kind = str(row.get("facility_type", "")).lower()
        name = str(row.get("name", "")).strip()
        if not name or (category != "hospital" and "ambulance" not in kind and "ambulance" not in name.lower()):
            continue
        text = " | ".join(filter(None, [name, "hospital" if category == "hospital" else "ambulance service", str(row.get("address", "")), str(row.get("area", "")), str(row.get("phone", "")), str(row.get("source", "OpenStreetMap")), "Location in Dhaka"])).strip()
        docs.append({"id": "osm:" + (str(row.get("osm_id") or "") or hashlib.sha1(text.encode()).hexdigest()[:16]), "kind": "facility", "name": name, "text": text, "metadata": {"latitude": row.get("latitude"), "longitude": row.get("longitude"), "address": row.get("address", ""), "phone": row.get("phone", ""), "category": category, "facility_type": kind, "source": row.get("source", "OpenStreetMap"), "verification_status": row.get("verification_status", "unverified")}})
    for row in directory:
        types = row.get("service_types", [])
        if not set(types).intersection({"emergency_hospital", "ambulance", "emergency_dispatch", "fire_service", "burn_care"}):
            continue
        contacts = row.get("contacts", [])
        contact_text = "; ".join(f"{c.get('label', 'Contact')}: {c.get('phone', '')}" for c in contacts)
        text = " | ".join(filter(None, [str(row.get("name", "")), ", ".join(types), str(row.get("area", "")), str(row.get("address", "")), str(row.get("description", "")), contact_text, str(row.get("city") or row.get("coverage") or "Dhaka"), str(row.get("source_url", ""))]))
        docs.append({"id": str(row.get("institution_id", "directory:" + hashlib.sha1(text.encode()).hexdigest()[:16])), "kind": "verified_directory", "name": str(row.get("name", "")), "text": text, "metadata": {"area": row.get("area"), "latitude": row.get("latitude"), "longitude": row.get("longitude"), "service_types": types, "contacts": contacts, "source_url": row.get("source_url", ""), "last_verified": row.get("last_verified", ""), "verification_method": row.get("verification_method", ""), "availability_status": row.get("availability_status", "unknown")}})
    return docs, [facilities_path, directory_path]


def embed_batch(key, texts):
    requests = [{
        "model": f"models/{MODEL}",
        "content": {"parts": [{"text": f"title: {text.split(' | ')[0]} | text: {text}"}]},
        "taskType": "RETRIEVAL_DOCUMENT",
        "outputDimensionality": DIMENSIONS,
    } for text in texts]
    body = json.dumps({"requests": requests}).encode()
    req = urllib.request.Request(API_URL, data=body, headers={"Content-Type": "application/json", "x-goog-api-key": key}, method="POST")
    for attempt in range(5):
        try:
            with urllib.request.urlopen(req, timeout=90) as response:
                result = json.loads(response.read())
            return [entry.get("values", []) for entry in result.get("embeddings", [])]
        except urllib.error.HTTPError as error:
            try:
                api_error = json.loads(error.read().decode("utf-8")).get("error", {})
            except (UnicodeDecodeError, json.JSONDecodeError):
                api_error = {}
            message = api_error.get("message") or str(error.reason)
            status = api_error.get("status") or ""
            if error.code == 429 and attempt < 4:
                match = re.search(r"retry in ([0-9.]+)s", message, re.IGNORECASE)
                wait = float(match.group(1)) + 2 if match else min(60 * (2 ** attempt), 300)
                print(f"Free-tier embedding rate limit reached; waiting {wait:.0f}s before retrying.")
                time.sleep(wait)
                continue
            raise SystemExit(f"Gemini embedding failed (HTTP {error.code} {status}): {message}") from None
        except urllib.error.URLError as error:
            if attempt < 4 and isinstance(error.reason, (TimeoutError, socket.timeout)):
                wait = 5 * (attempt + 1)
                print(f"Gemini response timed out; retrying this batch in {wait}s.")
                time.sleep(wait)
                continue
            raise SystemExit(f"Could not connect to the Gemini API: {error.reason}") from None
        except (TimeoutError, socket.timeout):
            if attempt < 4:
                wait = 5 * (attempt + 1)
                print(f"Gemini response timed out; retrying this batch in {wait}s.")
                time.sleep(wait)
                continue
            raise SystemExit("Gemini repeatedly timed out while returning embeddings. Saved progress is available; rerun the builder to resume.") from None


def main():
    key = api_key()
    docs, sources = make_documents()
    if not docs:
        raise SystemExit("No emergency facility records found to index.")
    source_hashes = {str(path.relative_to(ROOT)).replace("\\", "/"): hashlib.sha256(path.read_bytes()).hexdigest() for path in sources}
    output = ROOT / "ai_service" / "emergency_vector_index.json"
    progress_path = ROOT / "ai_service" / "emergency_vector_index.progress.json"
    vectors = []
    if progress_path.exists():
        try:
            progress = read_json(progress_path)
            if progress.get("embedding_model") == MODEL and progress.get("source_hashes") == source_hashes:
                vectors = progress.get("vectors", [])
        except (json.JSONDecodeError, OSError):
            vectors = []
    if len(vectors) > len(docs) or any(len(vector) != DIMENSIONS for vector in vectors):
        vectors = []
    if vectors:
        print(f"Resuming with {len(vectors)} of {len(docs)} saved embeddings")
    cached = {}
    if output.exists():
        try:
            previous = read_json(output)
            if previous.get("embedding_model") == MODEL and previous.get("dimensions") == DIMENSIONS:
                cached = {doc["text"]: doc["vector"] for doc in previous.get("documents", [])
                          if len(doc.get("vector", [])) == DIMENSIONS and "text" in doc}
        except (json.JSONDecodeError, OSError):
            pass
    for offset in range(len(vectors), len(docs), 8):
        batch = docs[offset:offset + 8]
        missing = list(dict.fromkeys(doc["text"] for doc in batch if doc["text"] not in cached))
        if missing:
            embedded = embed_batch(key, missing)
            if len(embedded) != len(missing) or any(len(vector) != DIMENSIONS for vector in embedded):
                raise SystemExit("Gemini returned an unexpected number or size of embeddings; vector index was not written.")
            cached.update(zip(missing, embedded))
        batch_vectors = [cached[doc["text"]] for doc in batch]
        if len(batch_vectors) != len(batch) or any(len(vector) != DIMENSIONS for vector in batch_vectors):
            raise SystemExit("Gemini returned an unexpected number or size of embeddings; vector index was not written.")
        vectors.extend(batch_vectors)
        progress_path.write_text(json.dumps({"embedding_model": MODEL, "source_hashes": source_hashes, "vectors": vectors}, separators=(",", ":")), encoding="utf-8")
        print(f"Embedded {len(vectors)} of {len(docs)} records", flush=True)
        if missing and offset + 8 < len(docs):
            time.sleep(0.2)
    for doc, vector in zip(docs, vectors):
        doc["vector"] = vector
    dimensions = len(vectors[0]) if vectors else 0
    if len(vectors) != len(docs) or not dimensions or any(len(vector) != dimensions for vector in vectors):
        raise SystemExit("Gemini returned an unexpected number or size of embeddings; vector index was not written.")
    index = {"version": 3, "embedding_model": MODEL, "dimensions": dimensions, "documents": docs, "source_hashes": source_hashes}
    temporary = output.with_suffix(".tmp")
    temporary.write_text(json.dumps(index, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    temporary.replace(output)
    progress_path.unlink(missing_ok=True)
    print(f"Wrote {len(docs)} Gemini vectors to {output}")


if __name__ == "__main__":
    main()
