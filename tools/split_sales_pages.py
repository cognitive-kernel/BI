import argparse
import copy
import hashlib
import json
import os
import uuid
import zipfile

STORE_SELLERS = [
    "فاطمه بیات",
    "مهسا طیبی",
    "سبا ایمانی",
    "نگار امینی",
    "مرضیه سعیدی",
    "فاطمه محمدیاری",
]
PROJECT_SELLERS = ["جلال کاویانی"]

# These are the seller-specific visual groups and their associated side controls
# in the supplied report layout. Shared KPI/chart visuals remain on both pages.
STORE_ONLY = {2, 4, 5, 6, 7, 8, 16, 17, 18, 23, 24, 25}
PROJECT_ONLY = {0, 19, 20, 22, 26, 27, 28, 30}


def page_filter(sellers, key):
    column = {
        "Column": {
            "Expression": {"SourceRef": {"Source": "t"}},
            "Property": "Seller_Name",
        }
    }
    return [{
        "name": f"FilterSalesAudience_{key}",
        "expression": {
            "Column": {
                "Expression": {"SourceRef": {"Entity": "Target"}},
                "Property": "Seller_Name",
            }
        },
        "type": "Categorical",
        "filter": {
            "Version": 2,
            "From": [{"Name": "t", "Entity": "Target", "Type": 0}],
            "Where": [{
                "Condition": {
                    "In": {
                        "Expressions": [column],
                        "Values": [[{"Literal": {"Value": f"'{seller}'"}}] for seller in sellers],
                    }
                }
            }],
        },
        "howCreated": 1,
        "isHiddenInViewMode": False,
    }]


def main():
    parser = argparse.ArgumentParser(
        description="Split the supplied sales report into store and project pages."
    )
    parser.add_argument("source", help="Path to the original PBIX file")
    parser.add_argument("-o", "--output", default=None, help="Output PBIX path")
    args = parser.parse_args()

    source = os.path.abspath(args.source)
    output = os.path.abspath(
        args.output or os.path.splitext(source)[0] + "-فروشگاهی-پروژه‌ای.pbix"
    )

    with zipfile.ZipFile(source, "r") as archive:
        entries = [(copy.copy(info), archive.read(info.filename))
                   for info in archive.infolist()]

    layout_index = next(
        i for i, (info, _) in enumerate(entries)
        if info.filename == "Report/Layout"
    )
    layout = json.loads(entries[layout_index][1].decode("utf-16le"))
    if len(layout.get("sections", [])) != 1:
        raise RuntimeError(
            f"Expected one source page, found {len(layout.get('sections', []))}"
        )

    original = layout["sections"][0]
    visuals = original["visualContainers"]
    if len(visuals) != 31:
        raise RuntimeError(f"Expected 31 source visuals, found {len(visuals)}")

    store_page = copy.deepcopy(original)
    store_page["displayName"] = "فروش فروشگاهی"
    store_page["ordinal"] = 0
    store_page["filters"] = json.dumps(
        page_filter(STORE_SELLERS, "Store"),
        ensure_ascii=False,
        separators=(",", ":"),
    )
    store_page["visualContainers"] = [
        copy.deepcopy(v) for i, v in enumerate(visuals) if i not in PROJECT_ONLY
    ]

    project_page_id = uuid.uuid4().hex[:20]
    project_page = copy.deepcopy(original)
    project_page["name"] = project_page_id
    project_page["displayName"] = "فروش پروژه‌ای"
    project_page["ordinal"] = 1
    project_page["filters"] = json.dumps(
        page_filter(PROJECT_SELLERS, "Project"),
        ensure_ascii=False,
        separators=(",", ":"),
    )
    project_page["visualContainers"] = [
        copy.deepcopy(v) for i, v in enumerate(visuals) if i not in STORE_ONLY
    ]

    layout["sections"] = [store_page, project_page]
    layout["pods"] = [
        {
            "name": "Pod3",
            "boundSection": store_page["name"],
            "referenceScope": 1,
            "config": "{}",
        },
        {
            "name": "Pod4",
            "boundSection": project_page_id,
            "referenceScope": 1,
            "config": "{}",
        },
    ]
    entries[layout_index] = (
        entries[layout_index][0],
        json.dumps(layout, ensure_ascii=False, separators=(",", ":")).encode("utf-16le"),
    )

    with zipfile.ZipFile(
        output, "w", compression=zipfile.ZIP_STORED, allowZip64=True
    ) as archive:
        for info, data in entries:
            archive.writestr(info, data)

    with zipfile.ZipFile(output, "r") as result, zipfile.ZipFile(source, "r") as original_zip:
        damaged_entry = result.testzip()
        if damaged_entry:
            raise RuntimeError(f"PBIX archive integrity check failed: {damaged_entry}")
        verified = json.loads(result.read("Report/Layout").decode("utf-16le"))
        if [p["displayName"] for p in verified["sections"]] != [
            "فروش فروشگاهی", "فروش پروژه‌ای"
        ]:
            raise RuntimeError("Unexpected output page names")
        for page, expected in zip(verified["sections"], [STORE_SELLERS, PROJECT_SELLERS]):
            filters = json.loads(page["filters"])
            values = filters[0]["filter"]["Where"][0]["Condition"]["In"]["Values"]
            actual = [v[0]["Literal"]["Value"].strip("'") for v in values]
            if actual != expected:
                raise RuntimeError(f"Incorrect seller filter on {page['displayName']}")
        if result.read("DataModel") != original_zip.read("DataModel"):
            raise RuntimeError("DataModel changed unexpectedly")
        for info in original_zip.infolist():
            if info.filename != "Report/Layout":
                if result.read(info.filename) != original_zip.read(info.filename):
                    raise RuntimeError(f"Unexpected PBIX component change: {info.filename}")

    digest = hashlib.sha256()
    with open(output, "rb") as file:
        for chunk in iter(lambda: file.read(1024 * 1024), b""):
            digest.update(chunk)

    print(json.dumps({
        "output": output,
        "bytes": os.path.getsize(output),
        "sha256": digest.hexdigest(),
        "pages": [
            {"name": p["displayName"], "visuals": len(p["visualContainers"])}
            for p in verified["sections"]
        ],
        "data_model_unchanged": True,
    }, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
