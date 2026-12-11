// "Send the log" of #log (mel_cgi_log_send_box): "What happened" and the button, shown by the script with fetch only
// (without it "Download the log" alone, as before). a=log_send: PHP builds the log of the download and sends it to the
// server of Melange; the code it gives back is shown with "Copy the code", a refusal - the line of PHP why.

import type { Api } from "./api";
import { copyText } from "./clipboard";
import { byId, ID, type Page } from "./dom";
import { failureText } from "./i18n";
import type { Lock } from "./lock";
import { addLine, encodedOr, show } from "./ui";

export function setupSendLog(page: Page, api: Api, lock: Lock): void {
  const { doc, texts } = page;
  const what = byId<HTMLTextAreaElement>(doc, ID.logWhat),
    button = byId<HTMLButtonElement>(doc, ID.logSend),
    results = byId(doc, ID.logSendResult),
    copy = byId<HTMLButtonElement>(doc, ID.logCopy);
  const sendText = button.textContent || "",
    copyLabel = copy.textContent || "";
  let code = "";
  byId(doc, ID.logSendBox).hidden = false;
  lock.hold(button);

  button.addEventListener("click", () => {
    if (!lock.free(button)) return;
    copy.hidden = true;
    // A broken character of the text (a lone surrogate) throws at once: the line why, nothing sent or locked.
    const pending = encodedOr(results, texts.badChars, () => api.logSend(what.value));
    if (!pending) return;
    lock.run(button, true);
    button.textContent = texts.logSending;
    results.textContent = "";
    pending.then((result) => {
      lock.run(button, false);
      button.textContent = sendText;
      if (result.kind !== "data") return show(results, "err", [failureText(texts, result)]);
      const answer = result.data;
      if (!answer.ok) return show(results, "err", [answer.msg]);
      code = answer.code;
      showCode();
      copy.textContent = copyLabel;
      copy.hidden = false;
    });
  });
  function showCode(): void {
    show(results, "ok", [texts.logCode.replace("%s", () => code)]);
  }
  copy.addEventListener("click", () => {
    copyText(doc, code).then((copied) => {
      if (copied) return void (copy.textContent = texts.logCopied);
      // Not copied (execCommand refused, the page over http): the code stays in its line, a warning under it, once.
      showCode();
      addLine(results, "warn", texts.logNotCopied);
    });
  });
}
