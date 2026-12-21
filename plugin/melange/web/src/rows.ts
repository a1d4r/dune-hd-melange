// The screen of the rows of the catalog (#rows): the list comes from the Dune when the screen opens; two parts, as
// the tabs of the catalog (CatRow.tab), each with its rows shown by groups (a group moves among the groups, a row
// within its group; a row of Melange (#init.own) is a group of its own without lines of rows) and all its groups, the
// rows of Melange first, one shown by the
// switch (Movies first, till the page is left); the rows shown go to the field cat_rows, a save posts it. The field stays as it is until the user changes something:
// no list, or none of its rows left, and the saved choice is not touched.

import type { Api, CatRow } from "./api";
import { byId, checkedValue, DATA, ID, NAME, type Page, VALUE, watchOf } from "./dom";
import { failureText, type Texts } from "./i18n";
import { addLine, show } from "./ui";

// The groups of mel_cat_group (catalog.php), in the order of the screen; any other one goes to the last, "other".
const GROUPS: readonly (readonly [string, keyof Texts])[] = [
  ["top", "groupTop"],
  ["fresh", "groupFresh"],
  ["ru", "groupRu"],
  ["ru-services", "groupRuServices"],
  ["genres", "groupGenres"],
  ["theme", "groupTheme"],
  ["studios", "groupStudios"],
  ["decades", "groupDecades"],
  ["years", "groupYears"],
  ["streaming", "groupStreaming"],
  ["world", "groupWorld"],
  ["runtime", "groupRuntime"],
  ["anime", "groupAnime"],
  ["other", "groupOther"],
];
const SCREEN = "#rows";
// Keys in the field: no key has a space (mel_cat_row).
const SEPARATOR = " ";
type Tab = CatRow["tab"];
// The parts of the screen, as the tabs of the catalog; in the field the keys of movies go first.
const TABS: readonly Tab[] = ["movie", "series"];

// A row of Melange as #init.own (mel_cat_pseudo of common.php): its name (the key <tab>/<name>, its group of its own),
// shown when the field has no key of it, its text.
export interface OwnRow {
  name: string;
  on: boolean;
  text: string;
}
// The one not there with "No torrents" (mel_tsl_on).
const TORRSERVER = "@torrserver";
// As mel_cat_pseudo_key (common.php): a key of a row of Melange, <tab>/<name>[:off] -> its tab, name, hidden; null - none.
export function ownKey(key: string, own: readonly OwnRow[]): { tab: Tab; name: string; off: boolean } | null {
  const m = /^(movie|series)\/(@[a-z]+)(:off)?$/.exec(key);
  return m && own.some((row) => row.name === m[2]) ? { tab: m[1] as Tab, name: m[2]!, off: !!m[3] } : null;
}
const isOwn = (key: string, own: readonly OwnRow[]): boolean => ownKey(key, own) !== null;
// As mel_cat_place_at (catalog.php): where the row of Melange name goes in order (the names of the rows of Melange
// shown, the other items anything): right after the nearest one before it in own that is in order, none - first.
export function ownAt(order: readonly string[], name: string, own: readonly OwnRow[]): number {
  let at = 0;
  for (const row of own) {
    if (row.name === name) break;
    const k = order.indexOf(row.name);
    if (k >= 0) at = k + 1;
  }
  return at;
}

const KNOWN = new Set(GROUPS.map(([group]) => group));
// As mel_cat_block (catalog.php): the group of a row on the screen, one not of GROUPS "other"; a row of Melange (by its
// key, ownKey) its own, its name. A row of the server never has a key of Melange (mel_cat_row), its group may start with
// @ (custom.@foo.x): "other" too.
export const groupOf = (row: Pick<CatRow, "key" | "group">, own: readonly OwnRow[]): string =>
  ownKey(row.key, own)?.name ?? (KNOWN.has(row.group) ? row.group : "other");

// As mel_cat_blocks (catalog.php): the rows by groups (groupOf), group => its rows, the groups in the order of their
// first row, the rows of each in their order.
export function blocksOf<T extends Pick<CatRow, "key" | "group">>(rows: readonly T[], own: readonly OwnRow[]): Map<string, T[]> {
  const blocks = new Map<string, T[]>();
  for (const row of rows) {
    const group = groupOf(row, own);
    blocks.set(group, [...(blocks.get(group) || []), row]);
  }
  return blocks;
}

// As mel_cat_by_groups (catalog.php): the keys of the rows with those of a group together (blocksOf).
export function byGroups(rows: readonly Pick<CatRow, "key" | "group">[], own: readonly OwnRow[]): string[] {
  return ([] as string[]).concat(...[...blocksOf(rows, own).values()].map((block) => block.map((row) => row.key)));
}

// The field cat_rows when changed: of each tab the keys shown in order, then those of the rows of Melange hidden,
// with :off. The row of TorrServer not on the screen (noTorrents: "No torrents" in effect, as mel_no_torrents) keeps
// its key as it was in the field at load (had, without :off), as on the Dune (mel_catv_lcfg_order_apply): shown - at
// its place, hidden - :off, none - none.
export function rowsField(chosen: Record<Tab, readonly string[]>, had: ReadonlySet<string>, noTorrents: boolean, own: readonly OwnRow[]): string {
  return ([] as string[])
    .concat(
      ...TABS.map((tab) => [
        ...chosen[tab],
        ...own
          .map(({ name }) => tab + "/" + name)
          .filter((key) => !chosen[tab].includes(key) && (!(noTorrents && key === tab + "/" + TORRSERVER) || had.has(key)))
          .map((key) => key + ":off"),
      ]),
    )
    .join(SEPARATOR);
}

// As mel_cat_tab_slots (catalog.php) of rows of the server: the keys shown on the tab in order. Of the server: those
// of the choice still in the list, else its start rows (mel_cat_user_rows), the rows of a group together. Of Melange
// (<tab>/@<name>): where its key stands, a group of rows where its first one; :off - hidden; the first key of a name
// counts. No key of it: shown when on by default, right after the nearest one before it in own that is shown, none -
// first. The start rows after them.
export function chosenKeys(rows: CatRow[], value: string, tab: Tab, own: readonly OwnRow[]): string[] {
  const of = rows.filter((row) => row.tab === tab);
  const by = new Map(of.map((row) => [row.key, row]));
  const keys = [...new Set(value.split(SEPARATOR))];
  const chosen = keys.filter((key) => by.has(key)).map((key) => by.get(key)!);
  const blocks = blocksOf(chosen.length ? chosen : of.filter((row) => row.home), own);
  // The blocks in their order: a group by its first row, a row of Melange by its key; name => shown, of those with a key.
  const order: string[] = [],
    seen = new Map<string, boolean>();
  for (const key of keys) {
    const row = by.get(key),
      keyOwn = ownKey(key, own);
    let id: string;
    if (row) id = groupOf(row, own);
    else if (keyOwn && keyOwn.tab === tab && !seen.has(keyOwn.name)) {
      seen.set(keyOwn.name, !keyOwn.off);
      if (keyOwn.off) continue;
      id = keyOwn.name;
    } else continue;
    if (!order.includes(id)) order.push(id);
  }
  for (const row of own) {
    if (!seen.has(row.name) && row.on) {
      order.splice(ownAt(order, row.name, own), 0, row.name);
      seen.set(row.name, true);
    }
  }
  order.push(...[...blocks.keys()].filter((id) => !order.includes(id)));
  return ([] as string[]).concat(...order.map((id) => (id[0] === "@" ? [tab + "/" + id] : blocks.get(id)!.map((row) => row.key))));
}

// The four moves of the screen: to the first place, one up, one down, to the last; the path of its icon (24×24); the
// place it moves an item at in a list of n.
const MOVES: readonly (readonly [keyof Texts, string, (at: number, n: number) => number])[] = [
  ["rowsTop", "M5 4h14M12 20V8M6 14l6-6 6 6", () => 0],
  ["rowsUp", "M12 19V5M5 12l7-7 7 7", (at) => at - 1],
  ["rowsDown", "M12 5v14M5 12l7 7 7-7", (at) => at + 1],
  ["rowsBottom", "M5 20h14M12 4v12M6 10l6 6 6-6", (_at, n) => n - 1],
];
const SVG = "http://www.w3.org/2000/svg";

// changed: the bar follows (a move is no change event of the form). own: the rows of Melange of #init.
export function setupRows(page: Page, api: Api, changed: () => void, own: readonly OwnRow[]): void {
  const { doc, form, texts } = page;
  const field = byId<HTMLInputElement>(doc, ID.rowsValue),
    status = byId(doc, ID.rowsStatus),
    retry = byId(doc, ID.rowsRetry),
    box = byId(doc, ID.rowsBox),
    results = byId(doc, ID.saveResult);
  const switchButton = (tab: Tab) => byId(doc, ID.rowsSwitch).querySelector<HTMLButtonElement>("[" + DATA.key + "=" + tab + "]")!;
  // Of each part: its box, its button in the switch, the rows shown by groups, all its rows by groups, the text
  // when its last row can't go.
  const parts: Record<Tab, { part: HTMLElement; button: HTMLButtonElement; shown: HTMLElement; groups: HTMLElement; last: keyof Texts }> = {
    movie: {
      part: byId(doc, ID.rowsMoviePart),
      button: switchButton("movie"),
      shown: byId(doc, ID.rowsMovies),
      groups: byId(doc, ID.rowsMovieGroups),
      last: "rowsLastMovie",
    },
    series: {
      part: byId(doc, ID.rowsSeriesPart),
      button: switchButton("series"),
      shown: byId(doc, ID.rowsSeries),
      groups: byId(doc, ID.rowsSeriesGroups),
      last: "rowsLastSeries",
    },
  };
  const groupText = new Map<string, string>([
    ...GROUPS.map(([group, text]) => [group, texts[text]] as const),
    ...own.map((row) => [row.name, row.text] as const),
  ]);
  const rowOf = new Map<string, CatRow>(),
    // The checkbox of each row in its group; the title of each group: its text and checkbox.
    boxes = new Map<string, HTMLInputElement>(),
    titles: { heading: Text; all: HTMLInputElement; name: string; keys: string[] }[] = [];
  // The rows shown of each part, those of a group together (byGroups).
  const chosen: Record<Tab, string[]> = { movie: [], series: [] };
  // The keys of the field as the page came, without :off (load); rowsField keeps the hidden row of TorrServer as it was.
  let had = new Set<string>();
  let state: "none" | "going" | "here" = "none",
    // The part shown; the other one keeps its choice, only hidden.
    current: Tab = "movie",
    // The line of rowsLast* under the save button, until a change.
    refused: HTMLElement | null = null;
  const isOn = (key: string) => chosen[rowOf.get(key)!.tab].includes(key);
  const nameOf = (group: string) => groupText.get(group)!;
  // As mel_no_torrents (common.php): not in effect with P2P of a made config ("Torrents").
  const noTorrents = () => checkedValue(form, NAME.noTorrents) === VALUE.deny && watchOf(form) !== VALUE.p2p;
  // Not on the screen: the row of TorrServer with "No torrents" in effect; its key stays as it is.
  const there = (key: string) => !(ownKey(key, own)?.name === TORRSERVER && noTorrents());
  // Where a row of Melange goes on among the rows shown of its tab (ownAt).
  const ownPlace = (tab: Tab, key: string): number => ownAt(chosen[tab].map((k) => ownKey(k, own)?.name ?? k), ownKey(key, own)!.name, own);

  // The rows shown of the part by groups, in their order: [group, its keys].
  function blocks(tab: Tab): [string, string[]][] {
    return [...blocksOf(chosen[tab].map((key) => rowOf.get(key)!), own)].map(([group, rows]) => [group, rows.map((row) => row.key)]);
  }
  // A row with its checkbox, in the list or a group.
  function checkRow(key: string): [HTMLLabelElement, HTMLInputElement] {
    const label = doc.createElement("label"),
      check = doc.createElement("input"),
      name = doc.createElement("span");
    label.className = "cr";
    check.type = "checkbox";
    check.checked = isOn(key);
    check.addEventListener("change", () => toggle([key], check));
    name.textContent = rowOf.get(key)!.name;
    label.append(check, name);
    return [label, check];
  }
  // The four buttons of the item at of the list (a group among the groups of the part, a row in its group), what is
  // moved named for a screen reader; done: the list moved. One that would not move it is off.
  function moveButtons<T>(list: T[], at: number, name: string, done: () => void): HTMLButtonElement[] {
    return MOVES.map(([text, path, place]) => {
      const to = place(at, list.length),
        button = doc.createElement("button"),
        icon = doc.createElementNS(SVG, "svg"),
        line = doc.createElementNS(SVG, "path");
      button.type = "button";
      button.className = "chk";
      button.setAttribute("aria-label", texts[text] + ": " + name);
      button.disabled = to === at || to < 0 || to >= list.length;
      for (const [k, v] of [["viewBox", "0 0 24 24"], ["width", "20"], ["height", "20"], ["fill", "none"], ["stroke", "currentColor"], ["stroke-width", "2"], ["aria-hidden", "true"]])
        icon.setAttribute(k!, v!);
      line.setAttribute("d", path);
      icon.appendChild(line);
      button.appendChild(icon);
      button.addEventListener("click", () => {
        list.splice(to, 0, list.splice(at, 1)[0]!);
        done();
        commit();
      });
      return button;
    });
  }
  function render(): void {
    for (const tab of TABS) {
      const { part, button, shown } = parts[tab],
        every = blocks(tab),
        all = every.filter(([, keys]) => there(keys[0]!));
      // A move puts the groups back in the order of the screen, one not on it right after the one it was after.
      const put = () => {
        const out = [...all];
        every.forEach((block, at) => {
          if (!all.includes(block)) out.splice(at ? out.indexOf(every[at - 1]!) + 1 : 0, 0, block);
        });
        chosen[tab] = ([] as string[]).concat(...out.map(([, keys]) => keys));
      };
      part.hidden = tab !== current;
      button.setAttribute("aria-pressed", tab === current ? "true" : "false");
      // Only the rows of the server: the rows of Melange were there before they could be chosen.
      button.querySelector("span")!.textContent = " · " + chosen[tab].filter((key) => !isOwn(key, own)).length;
      shown.textContent = "";
      all.forEach(([group, keys], at) => {
        const head = doc.createElement("div"),
          name = doc.createElement("span");
        head.className = "crh";
        name.textContent = nameOf(group);
        head.append(name, ...moveButtons(all, at, nameOf(group), put));
        shown.appendChild(head);
        // A row of Melange: its title only.
        if (group[0] === "@") return;
        // The moves of a row splice keys itself, the array in all: put() reads the move from there (a copy would lose it).
        keys.forEach((key, n) => {
          const line = doc.createElement("div");
          line.className = "cro";
          line.append(checkRow(key)[0], ...moveButtons(keys, n, rowOf.get(key)!.name, put));
          shown.appendChild(line);
        });
      });
    }
    boxes.forEach((check, key) => {
      check.checked = isOn(key);
      check.parentElement!.hidden = !there(key);
    });
    for (const { heading, all, name, keys } of titles) {
      const of = keys.filter(there),
        on = of.filter(isOn).length;
      heading.textContent = name + " · " + on + "/" + of.length;
      all.checked = on === of.length;
      all.indeterminate = on > 0 && on < of.length;
    }
  }
  // The field: rowsField with the keys snapshot of load().
  function commit(): void {
    if (refused) refused.remove();
    refused = null;
    field.value = rowsField(chosen, had, noTorrents(), own);
    render();
    changed();
  }
  // The checkbox of a row or of a group (keys: its rows): the ones not on go on, last in their group in the order of
  // keys, a group not shown last in the part, a row of Melange where it is by default (ownPlace); all on, all go off.
  function toggle(keys: string[], check: HTMLInputElement): void {
    const tab = rowOf.get(keys[0]!)!.tab;
    if (!keys.every(isOn)) {
      if (isOwn(keys[0]!, own)) for (const key of keys.filter((key) => !isOn(key))) chosen[tab].splice(ownPlace(tab, key), 0, key);
      else chosen[tab] = byGroups([...chosen[tab], ...keys.filter((key) => !isOn(key))].map((key) => rowOf.get(key)!), own);
    } else if (isOwn(keys[0]!, own) || chosen[tab].some((key) => !isOwn(key, own) && !keys.includes(key))) chosen[tab] = chosen[tab].filter((key) => !keys.includes(key));
    else {
      // Never an empty part: its last rows stay, the bar under the screen says why.
      check.checked = true;
      if (refused) refused.remove();
      refused = addLine(results, "warn", texts[parts[tab].last]);
      changed();
      return;
    }
    commit();
  }
  // The rows of Melange of the tab first, as a group.
  function buildGroups(rows: CatRow[], groupsBox: HTMLElement, tab: Tab): void {
    const of = new Map([["@", own.map((row) => rowOf.get(tab + "/" + row.name)!)], ...blocksOf(rows, own)]);
    for (const [group, text] of [["@", "groupOwn"] as const, ...GROUPS]) {
      const list = of.get(group);
      if (!list) continue;
      const details = doc.createElement("details"),
        summary = doc.createElement("summary"),
        all = doc.createElement("input"),
        heading = doc.createTextNode(""),
        keys = list.map((row) => row.key);
      details.className = "crg";
      all.type = "checkbox";
      all.setAttribute("aria-label", texts.rowsGroupAll + ": " + texts[text]);
      // A click on a form control in the summary leaves the details as they are (Chrome, WebKit and Firefox:
      // the activation is the control's); on the text it opens or closes them.
      all.addEventListener("change", () => toggle(keys.filter(there), all));
      summary.append(all, heading);
      details.appendChild(summary);
      for (const row of list) {
        const [label, check] = checkRow(row.key);
        boxes.set(row.key, check);
        details.appendChild(label);
      }
      titles.push({ heading, all, name: texts[text], keys });
      groupsBox.appendChild(details);
    }
  }
  function load(): void {
    if (state !== "none") return;
    had = new Set(field.value.split(SEPARATOR).map((key) => key.replace(/:off$/, "")));
    state = "going";
    retry.hidden = true;
    show(status, "hint", [texts.rowsLoading]);
    api.catRows(field.value).then((result) => {
      state = "none";
      if (result.kind !== "data" || !result.data.ok || !result.data.rows.length) {
        show(status, "err", [result.kind !== "data" ? failureText(texts, result) : texts.rowsNoList]);
        retry.hidden = false;
        return;
      }
      state = "here";
      // The field by the rows of the server (a row it moved: its new key), the field itself as it is till a change.
      const { rows, stale } = result.data,
        value = result.data.value ?? field.value;
      for (const row of rows) rowOf.set(row.key, row);
      if (stale) show(status, "warn", [texts.rowsStale]);
      else status.textContent = "";
      for (const tab of TABS) {
        for (const row of own)
          rowOf.set(tab + "/" + row.name, { key: tab + "/" + row.name, name: row.text, group: row.name, tab: tab, home: row.on });
        chosen[tab] = chosenKeys(rows, value, tab, own);
        buildGroups(
          rows.filter((row) => row.tab === tab),
          parts[tab].groups,
          tab,
        );
      }
      render();
      box.hidden = false;
    });
  }
  const opened = () => {
    if (doc.location.hash === SCREEN) load();
  };
  for (const tab of TABS)
    parts[tab].button.addEventListener("click", () => {
      current = tab;
      render();
    });
  retry.addEventListener("click", load);
  // "No torrents" or "Where to get films" changed: the row of TorrServer goes from the screen or comes back.
  for (const name of [NAME.noTorrents, NAME.watch])
    form.querySelectorAll("input[name=" + name + "]").forEach((radio) => radio.addEventListener("change", () => state === "here" && render()));
  doc.defaultView!.addEventListener("hashchange", opened);
  opened();
}
