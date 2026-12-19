// The tests of the services of "Internet speed" after setupSpeed (with fetch only): TorBox (tb.ts) and Real-Debrid
// (rd.ts) over their common part speedtest.ts; raw: #init.speed.

import type { Api } from "./api";
import type { Page } from "./dom";
import type { Lock } from "./lock";
import { setupRealDebrid } from "./rd";
import type { Speed } from "./speed";
import { parseSpeedNames } from "./speedtest";
import { setupTorBox } from "./tb";

export function setupSpeedServices(page: Page, api: Api, lock: Lock, speed: Speed, raw: unknown): void {
  const names = parseSpeedNames(raw);
  setupTorBox(page, api, lock, speed, names);
  setupRealDebrid(page, api, speed, names);
}
