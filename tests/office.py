"""Small, in-memory examples for the Office document preview."""
import base64
import io
import json
from zipfile import ZipFile, ZIP_DEFLATED


def office_samples(picture):
    def archive(parts):
        target = io.BytesIO()
        with ZipFile(target, "w", ZIP_DEFLATED) as package:
            for filename, body in parts.items():
                package.writestr(filename, body)
        return target.getvalue()

    def office_xml(kind, parts):
        content = "application/vnd.openxmlformats-officedocument." + kind + ".main+xml"
        return archive({"[Content_Types].xml": f'<Types><Override ContentType="{content}"/></Types>', **parts})

    yield "docx", office_xml("wordprocessingml.document", {
        "word/document.xml": '<document><body><p><r><t>Lisboa</t></r><blip embed="pic"/></p></body></document>',
        "word/_rels/document.xml.rels": '<Relationships><Relationship Id="pic" Target="media/map.png"/></Relationships>',
        "word/media/map.png": picture,
    })
    yield "xlsx", office_xml("spreadsheetml.sheet", {
        "xl/workbook.xml": '<workbook><sheets><sheet name="Cities" id="s"/></sheets></workbook>',
        "xl/_rels/workbook.xml.rels": '<Relationships><Relationship Id="s" Target="worksheets/sheet1.xml"/></Relationships>',
        "xl/worksheets/sheet1.xml": '<worksheet><sheetData><row><c r="A1" t="inlineStr"><is><t>Lisboa</t></is></c></row></sheetData></worksheet>',
    })
    yield "pptx", office_xml("presentationml.presentation", {
        "ppt/slides/slide1.xml": '<sld><sp><p><r><t>Lisboa</t></r></p></sp></sld>',
        "ppt/slides/slide2.xml": '<sld><sp><p><r><t>Porto</t></r></p></sp></sld>',
    })
    for extension, kind, xml in [
        ("odt", "text", '<text><p>Lisboa<frame><image href="Pictures/map.png"/></frame></p></text>'),
        ("ods", "spreadsheet", '<spreadsheet><table name="Cities"><table-row><table-cell><p>Lisboa</p></table-cell></table-row></table></spreadsheet>'),
        ("odp", "presentation", '<presentation><page><p>Lisboa</p></page></presentation>'),
    ]:
        parts = {"mimetype": "application/vnd.oasis.opendocument." + kind,
                 "content.xml": "<document-content><body>" + xml + "</body></document-content>"}
        if extension == "odt":
            parts["Pictures/map.png"] = picture
        yield extension, archive(parts)


def verify_office(request, messages, member, nonmember, picture):
    for extension, content in office_samples(picture):
        upload = ("map." + extension, "application/octet-stream", content)
        message = request(messages, 201, {"body": "Travel notes"}, member, upload=upload)["message"]
        file = message["attachment"]
        assert file["type"] == extension and file["bytes"] == len(content)
        path = "/" + file["path"]
        assert request(path, 200, token=member, binary=True) == content
        preview = path + "?preview=1"
        request(preview, 401, binary=True)
        request(preview, 404, token=nonmember, binary=True)
        doc = request(preview, 200, token=member)
        assert not doc["limited"] and "Lisboa" in json.dumps(doc["pages"]), extension
        if extension in ("docx", "odt"):
            assert doc["images"] == ["data:image/png;base64," + base64.b64encode(picture).decode()]
        if extension in ("xlsx", "ods"):
            assert "table" in doc["pages"][0][1]
        if extension == "pptx":
            assert len(doc["pages"]) == 2 and "Porto" in str(doc["pages"][1])
    print("All six Office formats, embedded pictures, tables, slides and chat membership checks passed.")
