#!/usr/bin/env python3
"""Writes the test page of render.sh, faults.sh, upgrade.sh and the stress test into a lab site: a page (Joomla: article)
and a widget or module next to it, with one element per case. The expected marks are in lib.sh.

Usage: pages.py <a site of lib.sh> [stress|a11y|panel]   prints the SQL statements; lib.sh's sql() runs them.
  stress: only the page "conditions-stress", with 40 lists and four conditions on each. All of them match, so the plugin
  does its most work and the page is the same without it.
  a11y: only the two pages of a11y.sh. "conditions-walk" has elements with conditions, some shown and some hidden,
  "conditions-plain" the shown ones and nothing else: without conditions, the hidden ones never written.
  panel: only the page "conditions-panel" for the editor, a headline with four conditions and a text with YOOtheme's own one.
"""
import json
import sys

site = sys.argv[1]
kind = (sys.argv[2:] or ["lab"])[0]
wordpress = site.startswith("wordpress")
many, one = ("posts.customPosts", "posts.customPost") if wordpress else ("customArticles", "customArticle")
order = {"order": "title", "order_direction": "ASC"}
all_items = {"limit": 100, **order}  # only a list knows "limit": with WP_DEBUG on, YOOtheme refuses an argument it does not know

yes, no = ("!!", ""), ("=", "nothing")


def condition(rule, field="title", **more):
    return {"name": field, "filters": {"condition": rule[0], "condition_value": rule[1], **more}}


def bound(first, second=None, mode="all", field="title", query=one, props=None):
    conditions = {"_condition": condition(first)}
    if second:
        conditions["_yoolab_condition_2"] = condition(second, field, yoolab_mode=mode)
    return {"query": {"name": query, "arguments": order}, "props": {**(props or {}), **conditions}}


def element(type_, props, source=None, children=None):
    return {k: v for k, v in {"type": type_, "props": props, "source": source, "children": children}.items() if v}


def text(mark, source=None):
    return element("text", {"content": mark}, source)


def section(elements, source=None):
    return element("section", {}, source, [element("row", {}, children=[element("column", {}, children=elements)])])


def layout(elements):
    return element("layout", {}, children=[section(elements)])


def nested(mark, type_, source):
    """A container with a condition and static content inside."""
    if type_ == "fragment":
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
    element("text", {}, {"query": {"name": many, "arguments": all_items}, "props": {
        "content": {"name": "title", "filters": {"before": "PAGE-ITEM "}},
        "_condition": condition(("~=", "Team")), "_yoolab_condition_2": condition(("$=", "s"), yoolab_mode="any")}}),
])
if kind == "stress":
    four = {"_condition": condition(yes), **{f"_yoolab_condition_{i}": condition(("!=", str(i))) for i in (2, 3, 4)}}
    page = layout([text("PAGE-ALWAYS")] + [
        element("text", {}, {"query": {"name": many, "arguments": all_items}, "props": {"content": {"name": "title"}, **four}}) for _ in range(40)])


def walk(plain):
    """What a visitor meets on the way through a page: headings, links, buttons, titles that open. With conditions, or plain."""
    def shown(node, source):
        return [node if plain else {**node, "source": source}]

    def gone(node, source=None):  # its texts begin with GONE
        return [] if plain else [{**node, "source": source or bound(yes, no)}]

    def heading(content, level="h2"):
        return element("headline", {"content": content, "title_element": level})

    def paragraph(name):
        return element("text", {"content": f'<p>{name} text with <a href="#{name.lower()}">{name} link</a>.</p>'})

    def button(name):
        return element("button", {}, children=[element("button_item", {"button_style": "default", "content": f"{name} button", "link": f"#{name.lower()}-button"})])

    def accordion(name):
        return element("accordion", {"collapsible": True}, children=[
            element("accordion_item", {"title": f"{name} one", "content": f"<p>{name} first answer.</p>"}),
            element("accordion_item", {"title": f"{name} two", "content": f"<p>{name} second answer.</p>"})])

    def card(name):
        return element("grid_item", {"title": f"{name} card", "content": f"<p>{name} card text.</p>", "link": f"#{name.lower()}-card"})

    both, either, neither = bound(yes, yes), bound(no, yes, "any"), bound(no, no, "any")
    grid = element("grid", {"show_title": True, "show_content": True, "show_link": True, "title_element": "h3", "link_text": "Read more"},
                   children=[card("First"), *gone(card("GONE")), *shown(card("Third"), both)])
    return element("layout", {}, children=[
        section([heading("Page heading", "h1"), paragraph("Always"), *gone(paragraph("GONE")), *shown(paragraph("Both"), both), *gone(button("GONE"), neither), *shown(button("Either"), either)]),
        *gone(section([heading("GONE section"), paragraph("GONE")])),
        *shown(section([heading("Shown section"), *gone(heading("GONE part", "h3")), *shown(heading("Shown part", "h3"), either), *gone(accordion("GONE")), *shown(accordion("Question"), both), grid]), both),
        section([heading("Last section"), paragraph("Last")]),
    ])


panel = layout([
    element("headline", {"title_element": "h2"}, {"query": {"name": one, "arguments": order}, "props": {
        "content": {"name": "title"}, "_condition": condition(yes), "_yoolab_condition_2": condition(("^=", "A"), yoolab_mode="any"),
        "_yoolab_condition_3": condition(("$=", "B")), "_yoolab_condition_4": condition(("~=", "C"))}}),
    text("PANEL-TEXT", bound(yes)),
])
pages = {"lab": {"conditions-lab": page}, "stress": {"conditions-stress": page}, "a11y": {"conditions-walk": walk(False), "conditions-plain": walk(True)},
         "panel": {"conditions-panel": panel}}[kind]
module = layout([text("MODULE-ALWAYS"), text("MODULE-AND-YES", bound(yes, yes)), text("MODULE-AND-NO", hidden)])


def value(content):
    return "CONVERT(0x" + content.encode().hex() + " USING utf8mb4)"


def saved(content):
    return value(f"<!-- {json.dumps(content)} -->")


def php(data):  # serialize() for strings, numbers and lists of them
    if isinstance(data, dict):
        return f"a:{len(data)}:{{" + "".join(php(k) + php(v) for k, v in data.items()) + "}"
    return f"i:{data};" if isinstance(data, int) else f's:{len(data.encode())}:"{data}";'


for slug, content in pages.items():
    if wordpress:
        print(f"""DELETE FROM #__posts WHERE post_name = '{slug}';
INSERT INTO #__posts (post_title, post_name, post_type, post_status, post_content, post_excerpt, to_ping, pinged, post_content_filtered,
    post_date, post_date_gmt, post_modified, post_modified_gmt)
    VALUES ('Conditions Lab', '{slug}', 'page', 'publish', {saved(content)}, '', '', '', '', NOW(), NOW(), NOW(), NOW());""")
    else:
        # state 0 would hide it; its own title is no team and does not end with "s".
        print(f"""DELETE FROM #__content WHERE alias = '{slug}';
INSERT INTO #__content (title, alias, introtext, `fulltext`, state, catid, created, publish_up, modified, images, urls, attribs, metadata, metakey, metadesc, access, language)
    VALUES ('Zone', '{slug}', '', {saved(content)}, 1, 2, NOW(), NOW() - INTERVAL 1 DAY, NOW(), '{{}}', '{{}}', '{{}}', '{{}}', '', '', 1, '*');""")

if kind in ("lab", "stress") and wordpress:
    widget = php({2: {"title": "", "content": json.dumps(module), "element": ""}, "_multiwidget": 1})
    print(f"""REPLACE INTO #__options (option_name, option_value, autoload) VALUES ('widget_builderwidget', {value(widget)}, 'yes'),
    ('sidebars_widgets', {value('a:2:{s:6:"bottom";a:1:{i:0;s:15:"builderwidget-2";}s:13:"array_version";i:3;}')}, 'yes');""")
elif kind in ("lab", "stress"):
    settings = json.dumps({"yooessentials": "", "layout": ""})
    print(f"""DELETE FROM #__modules_menu WHERE moduleid IN (SELECT id FROM #__modules WHERE title = 'conditions-lab');
DELETE FROM #__modules WHERE title = 'conditions-lab';
INSERT INTO #__modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language, publish_up)
    VALUES ('conditions-lab', '', {value(json.dumps(module))}, 1, 'bottom', 1, 'mod_yootheme_builder', 1, 0, {value(settings)}, 0, '*', NULL);
INSERT INTO #__modules_menu (moduleid, menuid) SELECT id, 0 FROM #__modules WHERE title = 'conditions-lab';""")
