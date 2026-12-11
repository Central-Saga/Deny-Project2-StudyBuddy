import { spawn } from "node:child_process";
import { existsSync } from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

const BROWSER_CANDIDATES = [
  "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe",
  "C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe",
  "C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe",
  "/usr/bin/chromium",
  "/usr/bin/chromium-browser",
  "/usr/bin/google-chrome",
];

function findBrowser() {
  for (const candidate of BROWSER_CANDIDATES) {
    if (existsSync(candidate)) {
      return candidate;
    }
  }
  return null;
}

function httpGet(targetPort, urlPath) {
  return new Promise((resolve, reject) => {
    const req = http.get({ host: "127.0.0.1", port: targetPort, path: urlPath }, (res) => {
      let body = "";
      res.on("data", (chunk) => {
        body += chunk;
      });
      res.on("end", () => resolve({ status: res.statusCode ?? 0, body }));
    });
    req.on("error", reject);
  });
}

async function waitUrl(targetPort, urlPath) {
  for (let i = 0; i < 60; i += 1) {
    try {
      const res = await httpGet(targetPort, urlPath);
      if (res.status === 200) {
        return res.body;
      }
    } catch {
      // Wait until service is up
    }
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(`Timed out waiting for http://127.0.0.1:${targetPort}${urlPath}`);
}

async function measureRouteCls(wsUrl, url, width, height) {
  const ws = new WebSocket(wsUrl);
  await new Promise((resolve, reject) => {
    ws.onopen = resolve;
    ws.onerror = reject;
  });

  let nextId = 1;
  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      const id = nextId++;
      const onMessage = (event) => {
        const msg = JSON.parse(String(event.data));
        if (msg.id === id) {
          ws.removeEventListener("message", onMessage);
          if (msg.error) {
            reject(new Error(msg.error.message));
          } else {
            resolve(msg.result);
          }
        }
      };
      ws.addEventListener("message", onMessage);
      ws.send(JSON.stringify({ id, method, params }));
    });

  try {
    await send("Page.enable");
    await send("Runtime.enable");
    await send("Emulation.setDeviceMetricsOverride", {
      width,
      height,
      deviceScaleFactor: 1,
      mobile: width < 500,
    });
    await send("Page.addScriptToEvaluateOnNewDocument", {
      source: `
        window.__cls = 0;
        window.__shifts = [];
        try {
          new PerformanceObserver((list) => {
            for (const entry of list.getEntries()) {
              if (!entry.hadRecentInput) {
                window.__cls += entry.value;
                window.__shifts.push({ value: entry.value, startTime: entry.startTime });
              }
            }
          }).observe({ type: "layout-shift", buffered: true });
        } catch {}
      `,
    });
    await send("Page.navigate", { url });
    await new Promise((r) => setTimeout(r, 2000));
    const evalRes = await send("Runtime.evaluate", {
      expression: "JSON.stringify({ cls: window.__cls, shifts: window.__shifts })",
      returnByValue: true,
    });
    return JSON.parse(evalRes.result.value);
  } finally {
    ws.close();
  }
}

async function main() {
  const browserPath = findBrowser();
  if (!browserPath) {
    console.error("No Chromium/Edge browser found on this machine.");
    process.exit(2);
  }

  const port = 3198;
  const cdpPort = 9223;
  const nextBin = path.join(frontendDir, "node_modules", "next", "dist", "bin", "next");

  const server = spawn(process.execPath, [nextBin, "start", "-p", String(port)], {
    cwd: frontendDir,
    stdio: ["ignore", "pipe", "pipe"],
  });

  const browser = spawn(
    browserPath,
    [
      "--headless=new",
      "--disable-gpu",
      "--no-sandbox",
      `--remote-debugging-port=${cdpPort}`,
      "about:blank",
    ],
    { stdio: "ignore" }
  );

  try {
    await waitUrl(port, "/");
    const targetsJson = await waitUrl(cdpPort, "/json");
    const targets = JSON.parse(targetsJson);
    const pageTarget = targets.find((t) => t.type === "page");
    if (!pageTarget?.webSocketDebuggerUrl) {
      throw new Error("Could not find CDP page target.");
    }

    console.log(`Browser: ${browserPath}`);
    for (const route of ["/", "/login", "/register"]) {
      for (const vp of [
        { name: "desktop (1440x900)", w: 1440, h: 900 },
        { name: "mobile (390x844)", w: 390, h: 844 },
      ]) {
        const res = await measureRouteCls(
          pageTarget.webSocketDebuggerUrl,
          `http://127.0.0.1:${port}${route}`,
          vp.w,
          vp.h
        );
        console.log(
          `${route.padEnd(10)} | ${vp.name.padEnd(18)} | CLS = ${res.cls.toFixed(6)} | shifts = ${res.shifts.length}`
        );
      }
    }
  } finally {
    browser.kill();
    server.kill();
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
