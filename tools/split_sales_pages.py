import argparse
import copy
import hashlib
import json
import os
import uuid
import zipfile

parser = argparse.ArgumentParser(description="Split the sales report into store and project pages.")
parser.add_argument("source", help="Path to the original PBIX file")
parser.add_argument("-o", "--output", default=None, help="Output PBIX path")
args = parser.parse_args()

source = os.path.abspath(args.source)
output = os.path.abspath(args.output or os.path.splitext(source)[0] + "-فروشگاهی-پروژه‌ای.pbix")
project_seller = "جلال کاویانی"
project_page_id = uuid.uuid4().hex[:20]

with zipfile.ZipFile(source, "r") as archive:
    entries = [(info, archive.read(info.filename)) for info in archive.infolist()]

layout_index = next(i for i, (info, _) in enumerate(entries) if info.filename == "Report/Layout")
layout = json.loads(entries[layout_index][1].decode("utf-16le"))
if len(layout.get("sections", [])) != 1:
    raise RuntimeError(f"Expected one source page, found {len(layout.get('sections', []))}")

original = layout["sections"][0]
visuals = original["visualContainers"]


def seller_filter(visual):
    try:
        filters = json.loads(visual.get("filters") or "[]")
    except Exception:
        return None
    for item in filters:
        column = item.get("expression", {}).get("Column", {})
        if column.get("Property") != "Seller_Name":
            continue
        if column.get("Expression", {}).get("SourceRef", {}).get("Entity") != "Target":
            continue
        try:
            condition = item["filter"]["Where"][0]["Condition"]
            values = (
                condition.get("In", {}).get("Values")
                or condition.get("Not", {}).get("Expression", {}).get("In", {}).get("Values")
                or []
            )
            if values:
                return values[0][0]["Literal"]["Value"].strip("'")
        except Exception:
            pass
    return None


project_visuals = [v for v in visuals if seller_filter(v) == project_seller]
store_visuals = [v for v in visuals if seller_filter(v) and seller_filter(v) != project_seller]
if len(project_visuals) != 1:
    raise RuntimeError(f"Expected one project visual for {project_seller}; found {len(project_visuals)}")
if len(store_visuals) != 12:
    raise RuntimeError(f"Expected 12 store seller visuals; found {len(store_visuals)}")


def page_filter(include_project):
    column = {"Column": {"Expression": {"SourceRef": {"Source": "t"}}, "Property": "Seller_Name"}}
    in_expression = {
        "In": {
            "Expressions": [column],
            "Values": [[{"Literal": {"Value": "'جلال کاویانی'"}}]],
        }
    }
    condition = {"In": in_expression} if include_project else {"Not": {"Expression": in_expression}}
    return [{
        "name": "FilterSalesAudience_" + ("Project" if include_project else "Store"),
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
            "Where": [{"Condition": condition}],
        },
        "howCreated": 1,
        "isHiddenInViewMode": False,
    }]


store_page = copy.deepcopy(original)
store_page["displayName"] = "فروش فروشگاهی"
store_page["ordinal"] = 0
store_page["filters"] = json.dumps(page_filter(False), ensure_ascii=False, separators=(",", ":"))
store_page["visualContainers"] = [
    visual for visual in copy.deepcopy(visuals) if seller_filter(visual) != project_seller
]

project_page = copy.deepcopy(original)
project_page["name"] = project_page_id
project_page["displayName"] = "فروش پروژه‌ای"
project_page["ordinal"] = 1
project_page["filters"] = json.dumps(page_filter(True), ensure_ascii=False, separators=(",", ":"))
project_page["visualContainers"] = [
    visual for visual in copy.deepcopy(visuals)
    if not seller_filter(visual) or seller_filter(visual) == project_seller
]

layout["sections"] = [store_page, project_page]
layout["pods"] = [
    {"name": "Pod3", "boundSection": original["name"], "referenceScope": 1, "config": "{}"},
    {"name": "Pod4", "boundSection": project_page_id, "referenceScope": 1, "config": "{}"},
]
entries[layout_index] = (
    entries[layout_index][0],
    json.dumps(layout, ensure_ascii=False, separators=(",", ":")).encode("utf-16le"),
)

with zipfile.ZipFile(output, "w", compression=zipfile.ZIP_STORED, allowZip64=True) as archive:
    for info, data in entries:
        archive.writestr(info, data)

with zipfile.ZipFile(output, "r") as archive:
    damaged_entry = archive.testzip()
    if damaged_entry:
        raise RuntimeError(f"PBIX archive integrity check failed: {damaged_entry}")
    verified = json.loads(archive.read("Report/Layout").decode("utf-16le"))
    assert [page["displayName"] for page in verified["sections"]] == [
        "فروش فروشگاهی", "فروش پروژه‌ای"
    ]
    assert len(json.loads(verified["sections"][0]["filters"])) == 1
    assert len(json.loads(verified["sections"][1]["filters"])) == 1

digest = hashlib.sha256()
with open(output, "rb") as file:
    for chunk in iter(lambda: file.read(1024 * 1024), b""):
        digest.update(chunk)

print(json.dumps({
    "output": output,
    "bytes": os.path.getsize(output),
    "sha256": digest.hexdigest(),
    "pages": [
        {"name": page["displayName"], "visuals": len(page["visualContainers"])}
        for page in verified["sections"]
    ],
}, ensure_ascii=False, indent=2))
