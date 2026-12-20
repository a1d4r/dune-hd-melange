// The texts of the script: #init.i18n, written by mel_cgi_js() in the language of the page.

import type { Failure } from "./api";

// The keys of #init.i18n: the one list (Texts, the contract test).
export const TEXT_KEYS = [
  "duplicate",
  // The title of a disabled "Duplicate": every server block is in use.
  "serversFull",
  "copySuffix",
  // "Server": the name of a block without one is "Server <n>".
  "server",
  "checking",
  "saving",
  "save",
  "saved",
  // Instead of "saved" when the config after the save failed: only the settings on the Dune are saved.
  "savedOnDune",
  // So, and the Debrid key held was not written (Keys: both of them).
  "savedOnDuneKey",
  "savedOnDuneKeys",
  // After "saved" when the rows of the catalog changed: the catalog takes them when it opens next.
  "rowsLater",
  "saveAndCreate",
  "creating",
  "updating",
  "resetting",
  // After "Saved": aio_sync timed out or no connection, by the save's aio (create, update, reset).
  "notCreated",
  "notUpdated",
  "notReset",
  // %s: the host of the server, %s: the name of the template.
  "resetConfirm",
  // The name of the mode P2P on the main screen.
  "modeP2p",
  "passCopied",
  "passNotCopied",
  // No answer at all: no connection; %d: the seconds waited.
  "noConnection",
  "timeout",
  "linkExpired",
  // A field of a check has a character that can't be sent (a lone half of a surrogate pair).
  "badChars",
  // %d: the HTTP status.
  "httpError",
  // The format error of own JacRed (jr_speed sends it with bad: "format").
  "jacredFormat",
  "ownJacred",
  // In the line of "Check" of own JacRed.
  "releases",
  // A JacRed of "Compare speed" that answered none of the probes.
  "noAnswer",
  "yes",
  "no",
  "seconds",
  // "Check" or a card of "Compare speed" of JacRed when a save stopped the probes (a 403: linkExpired).
  "stopped",
  // The values of the lines of the main screen (as mel_cgi_rows).
  "watchOwn",
  "needKey",
  "needLink",
  // Lampac without its address (v2).
  "needAddress",
  "viaTs",
  "tsDune",
  "tsOptional",
  "noServers",
  // The line of the AIOStreams server: own one without the host of an address.
  "ownAioServer",
  // The line of the appearance: the logo in place of the title, the title as text; " · " the IMDb rating on posters, none.
  "logoOn",
  "logoOff",
  "ratingOn",
  "ratingOff",
  // The count of the changes by the bar of the save, %d: the count; the forms of plural() (English: one, many).
  "changeOne",
  "changeFew",
  "changeMany",
  // The screen of the rows of the catalog: the state of the list, the last row of movies, of series can't go, its buttons,
  // the checkbox of all the rows of a group.
  "rowsLoading",
  "rowsNoList",
  "rowsStale",
  "rowsLastMovie",
  "rowsLastSeries",
  "rowsTop",
  "rowsUp",
  "rowsDown",
  "rowsBottom",
  "rowsGroupAll",
  // The rows of Melange (OWN of rows.ts) and their group in "All rows".
  "rowContinue",
  "rowMylist",
  "rowDisk",
  "rowTorrserver",
  "groupOwn",
  // The names of the groups of rows (rows.ts).
  "groupTop",
  "groupFresh",
  "groupRu",
  "groupRuServices",
  "groupGenres",
  "groupTheme",
  "groupStudios",
  "groupDecades",
  "groupYears",
  "groupStreaming",
  "groupWorld",
  "groupRuntime",
  "groupAnime",
  "groupOther",
  // The import of a file of the settings (backup.ts): the question before it (a file with another link of the page:
  // the second one), while it goes, a file too big for one, a file the browser could not read.
  "importConfirm",
  "importConfirmLink",
  "importing",
  "importTooBig",
  "importUnread",
  // The sources (profiles.ts): the mark of the main one, of one without its config, the link of a new one, the line
  // instead of it (the sources full), the question before "Delete" (%s: its name) and its end for the main one (%s: the
  // name of the one that becomes it).
  "profileMain",
  "profileNoConf",
  "profileNew",
  "profilesFull",
  "profileDeleteConfirm",
  "profileDeleteMain",
  // "Скрытые" (hidden.ts): the line of an empty list, the button of a title.
  "hiddenNone",
  "hiddenReturn",
  // "Send the log" (sendlog.ts): its button while it goes, the line of the code (%s), "Copy the code" once copied, the warning
  // when not.
  "logSending",
  "logCode",
  "logCopied",
  "logNotCopied",
  // "Internet speed" (speed.ts): the button and the line on #speed while a test goes (%d of %d: of the requests of a
  // service), the time left (%d: seconds), the button after it.
  "speedChecking",
  "speedCheckingOf",
  "speedLeft",
  "speedAgain",
  // A speed: %d Mbps; what it is enough for - from 100, 25, 10 Mbps, less (speedScale).
  "speedMbps",
  "speedRemux",
  "speedWebdl",
  "speedHd",
  "speedLow",
  // The answers of Yandex Internetometer: the speed (%s: speedMbps), no connection at all, no data from its servers.
  "speedNet",
  "speedOffline",
  "speedYaCut",
  // The line of a test on #speed when the Dune did not answer (its screen says why: failureText).
  "speedNoDune",
  // The tests of TorBox and Real-Debrid (tb.ts, rd.ts). The line of Yandex in them (%s: speedMbps); a server not loading,
  // not responding.
  "speedNetOf",
  "speedCut",
  "speedOff",
  // TorBox: the fastest server, the one of the account (%s: its name) and its mark after a name; "Choose this server",
  // while it goes, done, its error (%s: an HTTP code, a code of TorBox, curl N; ...Fail: none of them); instead of it with no key (and the
  // link to #src).
  "speedFastest",
  "speedCurrent",
  "speedCurMark",
  "speedChoose",
  "speedSaving",
  "speedChanged",
  "speedSetErr",
  "speedSetFail",
  "speedNoKey",
  "speedEnterKey",
  // The others (%d: how many), "Check all servers" and its time, the phrase while it goes (%d: of the servers left;
  // ...One: the form of 1, 21... in Russian, of 1 in English).
  "speedOthers",
  "speedAll",
  "speedAllTime",
  "speedTbAll",
  "speedTbAllOne",
  // No server of the service loading; no list of TorBox.
  "speedTbCut",
  "speedRdCut",
  "speedTbNoList",
  // Real-Debrid: its speed (%s: N Mbps or N–M Mbps); some servers not loading (%d of %d; ...One: of one).
  "speedRange",
  "speedRdPartOne",
  "speedRdPart",
] as const;

export type Texts = Record<(typeof TEXT_KEYS)[number], string>;

// Why a request gave no answer to show.
export function failureText(texts: Texts, failure: Failure): string {
  if (failure.kind === "net") return texts.noConnection;
  if (failure.kind === "timeout") return texts.timeout.replace("%d", String(failure.seconds));
  if (failure.status === 403) return texts.linkExpired;
  return texts.httpError.replace("%d", String(failure.status));
}

// The form of a count n in language lang: Russian has three (1, 2-4, 5-20 and 11-14), English two (one, many).
export function pluralForm(lang: string, n: number): "one" | "few" | "many" {
  const ten = n % 10,
    hundred = n % 100;
  if (lang !== "ru") return n === 1 ? "one" : "many";
  if (ten === 1 && hundred !== 11) return "one";
  if (ten >= 2 && ten <= 4 && (hundred < 12 || hundred > 14)) return "few";
  return "many";
}

// The form of the count n of the changes.
export function plural(texts: Texts, lang: string, n: number): string {
  const form = pluralForm(lang, n);
  return texts[form === "one" ? "changeOne" : form === "few" ? "changeFew" : "changeMany"].replace("%d", String(n));
}
