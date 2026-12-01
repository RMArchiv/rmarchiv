"""Offline preparation and summary of Ubuntu OSV querybatch data.

Use only source package metadata extracted from the exact worker image.
The operator downloads the response separately; never pass game data.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re

MAX_BYTES = 2 * 1024 * 1024
ECOSYSTEM = "Ubuntu:26.04"
CONTROL = {"package": {"ecosystem": ECOSYSTEM, "name": "libarchive"},
           "version": "3.8.5-1ubuntu2"}
CONTROL_ID = "USN-8292-1"


def read_limited(path):
    with path.open("rb") as stream:
        data = stream.read(MAX_BYTES + 1)
    if not data or len(data) > MAX_BYTES:
        raise ValueError("Invalid input length")
    return data


def prepare(manifest):
    rows = set()
    for line in manifest.decode("ascii").splitlines():
        fields = line.split("\t")
        if (len(fields) != 2 or not re.fullmatch(r"[a-z0-9][a-z0-9+.-]*", fields[0])
                or not re.fullmatch(r"[0-9][a-zA-Z0-9.+:~\-]*", fields[1])):
            raise ValueError("Invalid source package record")
        rows.add(tuple(fields))
    if not 1 <= len(rows) <= 500:
        raise ValueError("Invalid package count")
    return {"queries": [{"package": {"ecosystem": ECOSYSTEM, "name": name},
                         "version": version} for name, version in sorted(rows)] + [CONTROL]}


def summarize(manifest, query, response):
    expected = prepare(manifest)
    if query != expected:
        raise ValueError("Query does not match package manifest")
    results = response.get("results") if isinstance(response, dict) else None
    if not isinstance(results, list) or len(results) != len(expected["queries"]):
        raise ValueError("Incomplete OSV response")
    matches = []
    for package, result in zip(expected["queries"], results):
        if not isinstance(result, dict) or set(result) - {"vulns", "next_page_token"} or result.get("next_page_token"):
            raise ValueError("Unexpected or paginated OSV response")
        vulnerabilities = result.get("vulns", [])
        if not isinstance(vulnerabilities, list):
            raise ValueError("Invalid OSV vulnerability list")
        ids = []
        for vuln in vulnerabilities:
            if not isinstance(vuln, dict) or not re.fullmatch(
                    r"(?:UBUNTU-CVE-[0-9]{4}-[0-9]+|USN-[0-9]+-[0-9]+)", str(vuln.get("id", ""))):
                raise ValueError("Unexpected advisory identifier")
            ids.append(vuln["id"])
        if len(set(ids)) != len(ids):
            raise ValueError("Duplicate advisory identifier")
        matches.append({"package": package["package"]["name"],
                        "version": package["version"], "advisories": sorted(ids)})
    control = matches.pop()
    if CONTROL_ID not in control["advisories"]:
        raise ValueError("Known historical positive control not found")
    findings = [item for item in matches if item["advisories"]]
    return {"source_versions": len(matches), "matched_source_versions": len(findings),
            "advisory_matches": sum(len(item["advisories"]) for item in findings),
            "distinct_advisories": len({v for item in findings for v in item["advisories"]}),
            "positive_control_matches": len(control["advisories"]),
            "findings": findings, "review_only": True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("manifest", type=Path)
    parser.add_argument("--query", type=Path)
    parser.add_argument("--response", type=Path)
    args = parser.parse_args()
    manifest = read_limited(args.manifest)
    if not args.query and not args.response:
        print(json.dumps(prepare(manifest), sort_keys=True))
        return 0
    if not args.query or not args.response:
        parser.error("--query and --response must be provided together")
    query, response = read_limited(args.query), read_limited(args.response)
    report = summarize(manifest, json.loads(query), json.loads(response))
    report.update(manifest_sha256=hashlib.sha256(manifest).hexdigest(),
                  query_sha256=hashlib.sha256(query).hexdigest(),
                  response_sha256=hashlib.sha256(response).hexdigest())
    print(json.dumps(report, sort_keys=True))
    return 1 if report["advisory_matches"] else 0


if __name__ == "__main__":
    raise SystemExit(main())
