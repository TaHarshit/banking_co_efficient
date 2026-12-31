import os
from pathlib import Path
from dotenv import load_dotenv
from qdrant_client import QdrantClient

env_path = Path(__file__).resolve().parent.parent / ".env"
load_dotenv(env_path)

COLLECTIONS_TO_PURGE = ["past_cases", "analyzed_cases"]


def get_qdrant_client() -> QdrantClient:
    api_key = os.getenv("QDRANT_API_KEY") or None
    hosts_to_try = [os.getenv("QDRANT_HOST", "qdrant"), "banking-qdrant", "localhost"]
    for host in hosts_to_try:
        try:
            client = QdrantClient(host=host, port=6333, api_key=api_key, timeout=10)
            client.get_collections()
            print(f"Connected to Qdrant at {host}:6333")
            return client
        except Exception:
            continue
    raise RuntimeError("Could not connect to any Qdrant host.")


def main() -> None:
    client = get_qdrant_client()

    before = [c.name for c in client.get_collections().collections]
    print(f"Collections BEFORE purge: {before}")

    for coll in COLLECTIONS_TO_PURGE:
        if coll in before:
            client.delete_collection(collection_name=coll)
            print(f"Deleted collection: {coll}")
        else:
            print(f"Collection not present (already clean): {coll}")

    after = [c.name for c in client.get_collections().collections]
    print(f"Collections AFTER purge: {after}")

    for coll in after:
        info = client.get_collection(coll)
        print(f"Remaining collection '{coll}': points_count={info.points_count}")


if __name__ == "__main__":
    main()

