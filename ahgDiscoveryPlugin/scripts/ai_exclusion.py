"""
Records excluded from AI processing (catalogue#334), for the discovery indexers.

The rule (editor settings on a record or a higher level, and ICIP protection) lives in
the framework's AiExclusionService; this asks it through `bin/atom ai:excluded-ids`.
If the list cannot be read, the indexer stops: indexing nothing is safer than indexing
records a community asked to keep out of AI tools.
"""
import os
import subprocess
import sys
from pathlib import Path


def atom_root(default: str = "") -> str:
    return default or os.environ.get("ATOM_ROOT") or str(Path(__file__).resolve().parents[3])


def load_excluded_ids(root: str) -> set:
    cli = os.path.join(root, "atom-framework", "bin", "atom")
    try:
        out = subprocess.run(["php", cli, "ai:excluded-ids"], cwd=root, capture_output=True, text=True, timeout=600)
    except Exception as e:  # noqa: BLE001
        sys.exit(f"Stopped: could not read the AI exclusion list ({e}).")
    if out.returncode != 0:
        sys.exit("Stopped: could not read the AI exclusion list (" + (out.stderr or out.stdout).strip()[:300] + ").")
    return {int(x) for x in out.stdout.split() if x.isdigit()}
