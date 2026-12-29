#!/usr/bin/env python3
"""Writes the test page of places.sh, faults.sh, upgrade.sh and the stress test into a lab site: a page (Joomla: article)
and a widget or module next to it, with one element per case. The expected marks are in lib.sh.

Usage: pages.py <wordpress|joomla|joomla54> [stress]   prints the SQL statements; lib.sh's sql() runs them.
  stress: only the page "conditions-stress", with 40 lists and four conditions on each. All of them match, so the plugin
  does its most work and the page is the same without it.
"""
import json
import sys

site = sys.argv[1]
stress = sys.argv[2:] == ["stress"]
slug = "conditions-stress" if stress else "conditions-lab"
wordpress = site == "wordpress"
many, one = ("posts.customPosts", "posts.customPost") if wordpress else ("customArticles", "customArticle")
order = {"limit": 100, "order": "title", "order_direction": "ASC"}

yes, no = ("!!", ""), ("=", "nothing")


def condition(rule, field="title", **more):
    return {"name": field, "filters": {"condition": rule[0], "condition_value": rule[1], **more}}


def bound(first, second=None, mode="all", field="title", query=one, props=None):
    conditions = {"_condition": condition(first)}
    if second:
        conditions["_yoolab_condition_2"] = condition(second, field, yoolab_mode=mode)
    return {"query": {"name": query, "arguments": order}, "props": {**(props or {}), **conditions}}


def element(kind, props, source=None, children=None):
    return {k: v for k, v in {"type": kind, "props": props, "source": source, "children": children}.items() if v}


def text(mark, source=None):
    return element("text", {"content": mark}, source)


def layout(elements):
    return element("layout", {}, children=[element("section", {}, children=[element("row", {}, children=[element("column", {}, children=elements)])])])


def nested(mark, kind, source):
    """A container with a condition and static content inside."""
    if kind == "fragment":
        return element("fragment", {}, source, [element("row", {}, children=[element("column", {}, children=[text(mark)])])])
    return element("grid", {}, source, [element("grid_item", {"content": mark})])


hidden = bound(yes, no)
page = layout([
    text("PAGE-ALWAYS"),
    text("PAGE-NATIVE-YES", bound(yes)),
    text("PAGE-NATIVE-NO", bound(no)),
    text("PAGE-AND-YES", bound(yes, yes)),
    text("PAGE-AND-NO", hidden),
    text("PAGE-OR-YES", bound(no, yes, "any")),
    text("PAGE-OR-NO", bound(no, no, "any")),
    # The field does not exist (another plugin was removed): "is empty" cannot be answered.
    text("PAGE-GONE", bound(yes, ("!", ""), field="gone")),
    nested("PAGE-AND-NO", "fragment", hidden),
    nested("PAGE-AND-NO", "grid", hidden),
    element("map", {}, hidden, [element("map_item", {"location": "1,1", "title": "PAGE-AND-NO"})]),
    # A list: five of the eight titles contain "Team" or end with "s".
    element("text", {}, {"query": {"name": many, "arguments": order}, "props": {
        "content": {"name": "title", "filters": {"before": "PAGE-ITEM "}},
        "_condition": condition(("~=", "Team")), "_yoolab_condition_2": condition(("$=", "s"), yoolab_mode="any")}}),
])
if stress:
    four = {"_condition": condition(yes), **{f"_yoolab_condition_{i}": condition(("!=", str(i))) for i in (2, 3, 4)}}
    page = layout([text("PAGE-ALWAYS")] + [
        element("text", {}, {"query": {"name": many, "arguments": order}, "props": {"content": {"name": "title"}, **four}}) for _ in range(40)])
module = layout([text("MODULE-ALWAYS"), text("MODULE-AND-YES", bound(yes, yes)), text("MODULE-AND-NO", hidden)])


def value(content):
    return "CONVERT(0x" + content.encode().hex() + " USING utf8mb4)"


def saved(content):
    return value(f"<!-- {json.dumps(content)} -->")


if wordpress:
    def php(data):  # serialize() for strings, numbers and lists of them
        if isinstance(data, dict):
            return f"a:{len(data)}:{{" + "".join(php(k) + php(v) for k, v in data.items()) + "}"
        return f"i:{data};" if isinstance(data, int) else f's:{len(data.encode())}:"{data}";'

    widget = php({2: {"title": "", "content": json.dumps(module), "element": ""}, "_multiwidget": 1})
    print(f"""DELETE FROM #__posts WHERE post_name = '{slug}';
INSERT INTO #__posts (post_title, post_name, post_type, post_status, post_content, post_excerpt, to_ping, pinged, post_content_filtered,
    post_date, post_date_gmt, post_modified, post_modified_gmt)
    VALUES ('Conditions Lab', '{slug}', 'page', 'publish', {saved(page)}, '', '', '', '', NOW(), NOW(), NOW(), NOW());
REPLACE INTO #__options (option_name, option_value, autoload) VALUES ('widget_builderwidget', {value(widget)}, 'yes'),
    ('sidebars_widgets', {value('a:2:{s:6:"bottom";a:1:{i:0;s:15:"builderwidget-2";}s:13:"array_version";i:3;}')}, 'yes');""")
else:
    settings = json.dumps({"yooessentials": "", "layout": ""})
    # state 0 would hide it; its own title is no team and does not end with "s".
    print(f"""DELETE FROM #__content WHERE alias = '{slug}';
INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
    VALUES ('Zone', '{slug}', '', {saved(page)}, 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{{}}', '{{}}', '{{}}', '{{}}', '', '', 1, '*');
DELETE FROM #__modules_menu WHERE moduleid IN (SELECT id FROM #__modules WHERE title = 'conditions-lab');
DELETE FROM #__modules WHERE title = 'conditions-lab';
INSERT INTO #__modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language, publish_up)
    VALUES ('conditions-lab', '', {value(json.dumps(module))}, 1, 'bottom', 1, 'mod_yootheme_builder', 1, 0, {value(settings)}, 0, '*', NULL);
INSERT INTO #__modules_menu (moduleid, menuid) SELECT id, 0 FROM #__modules WHERE title = 'conditions-lab';""")
