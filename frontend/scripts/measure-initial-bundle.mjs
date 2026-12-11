import { spawn } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";
import zlib from "node:zlib";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");
const nextDir = path.join(frontendDir, ".next");

function fetchRoute(port, urlPath) {
  return new Promise((resolve, reject) => {
    const req = http.get({ host: "127.0.0.1", port, path: urlPath }, (res) => {
      let body = "";
      res.on("data", (chunk) => {
        body += chunk;
      });
      res.on("end", () => {
        resolve({
          status: res.statusCode ?? 0,
          location: res.headers.location ?? null,
          body,
        });
      });
    });
    req.on("error", reject);
  });
}

async function waitForServer(port) {
  for (let i = 0; i < 60; i += 1) {
    try {
      const res = await fetchRoute(port, "/");
      if (res.status >= 200 && res.status < 500) {
        return;
      }
    } catch {
      // Wait for Next.js server to bind
    }
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(`Next.js server on port ${port} did not become ready in time.`);
}

export function extractScriptPaths(html) {
  const regex = /src="(\/_next\/static\/chunks\/[^"]+\.js(?:\?[^"]*)?)"/g;
  const seen = new Set();
  for (const match of html.matchAll(regex)) {
    const cleanPath = match[1].split("?")[0];
    seen.add(cleanPath);
  }
  return [...seen];
}

export function measureChunkFiles(scriptPaths) {
  let totalRawBytes = 0;
  let totalGzipBytes = 0;
  const chunks = [];

  for (const scriptPath of scriptPaths) {
    const relPath = scriptPath.replace(/^\/_next\//, "");
    const absPath = path.join(nextDir, relPath);
    if (!existsSync(absPath)) {
      throw new Error(`Referenced JS chunk not found on disk: ${absPath}`);
    }
    const buf = readFileSync(absPath);
    const gzipBytes = zlib.gzipSync(buf).length;
    totalRawBytes += buf.length;
    totalGzipBytes += gzipBytes;
    chunks.push({
      path: scriptPath,
      file: path.basename(absPath),
      rawBytes: buf.length,
      gzipBytes,
      rawKB: Number((buf.length / 1024).toFixed(2)),
      gzipKB: Number((gzipBytes / 1024).toFixed(2)),
    });
  }

  chunks.sort((a, b) => b.gzipBytes - a.gzipBytes);
  return {
    chunkCount: chunks.length,
    totalRawBytes,
    totalGzipBytes,
    totalRawKB: Number((totalRawBytes / 1024).toFixed(2)),
    totalGzipKB: Number((totalGzipBytes / 1024).toFixed(2)),
    chunks,
  };
}

async function main() {
  if (!existsSync(path.join(nextDir, "BUILD_ID"))) {
    throw new Error(
      "frontend/.next/BUILD_ID not found. Run `npm --prefix frontend run build` first."
    );
  }

  const args = process.argv.slice(2);
  const jsonOutput = args.includes("--json");
  const portArg = args.find((a) => a.startsWith("--port="));
  const port = portArg ? Number(portArg.split("=")[1]) : 3199;
  const routes = ["/", "/login", "/register"];
  const protectedRoutes = ["/dashboard", "/admin"];

  const nextBin = path.join(frontendDir, "node_modules", "next", "dist", "bin", "next");
  const server = spawn(process.execPath, [nextBin, "start", "-p", String(port)], {
    cwd: frontendDir,
    stdio: ["ignore", "pipe", "pipe"],
  });

  try {
    await waitForServer(port);
    const report = { routes: {}, protectedRedirects: {} };

    for (const route of routes) {
      const res = await fetchRoute(port, route);
      const scriptPaths = extractScriptPaths(res.body);
      const metrics = measureChunkFiles(scriptPaths);
      report.routes[route] = {
        status: res.status,
        ...metrics,
      };
    }

    for (const route of protectedRoutes) {
      const res = await fetchRoute(port, route);
      report.protectedRedirects[route] = {
        status: res.status,
        location: res.location,
      };
    }

    if (jsonOutput) {
      console.log(JSON.stringify(report, null, 2));
    } else {
      for (const [route, data] of Object.entries(report.routes)) {
        console.log(
          `\n=== ${route} (HTTP ${data.status}) | chunks=${data.chunkCount} | raw=${data.totalRawKB} KB | gzip=${data.totalGzipKB} KB ===`
        );
        for (const c of data.chunks) {
          console.log(`  - ${c.file}: ${c.gzipKB} KB gzip (${c.rawKB} KB raw)`);
        }
      }
      console.log("\n=== Protected Route Guards (no cookie) ===");
      for (const [route, data] of Object.entries(report.protectedRedirects)) {
        console.log(`  - ${route}: HTTP ${data.status} -> ${data.location}`);
      }
    }
  } finally {
    server.kill();
  }
}

if (process.argv[1] && path.resolve(process.argv[1]) === __filename) {
  main().catch((err) => {
    console.error(err);
    process.exit(1);
  });
}
