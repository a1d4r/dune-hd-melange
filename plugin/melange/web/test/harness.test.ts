// The harness: a request without a prepared reply fails the test at cleanup with its URL; NET is a planned network failure.

import { afterEach, expect, test } from "bun:test";
import { ID } from "../src/dom";
import { cleanup, NET, open, TOKEN } from "./harness";

afterEach(cleanup);

test("a request without a prepared reply fails cleanup with its URL", async () => {
  const page = open("filled");
  await page.click(ID.manifestCheck);
  expect(() => cleanup()).toThrow("no reply prepared for: " + TOKEN + "&a=aio_check&ajax=1");
});

test("NET is a planned network failure: cleanup passes", async () => {
  const page = open("filled");
  page.replies.push(NET);
  await page.click(ID.manifestCheck);
  expect(() => cleanup()).not.toThrow();
});
