import { spawn } from "node:child_process";
import { existsSync } from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");
const nextDir = path.join(frontendDir, ".next");

function fetchRoute(port, urlPath, cookie = null) {
  return new Promise((resolve, reject) => {
    const headers = {};
    if (cookie) {
      headers.Cookie = cookie;
    }
    const req = http.get({ host: "127.0.0.1", port, path: urlPath, headers }, (res) => {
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

function startMockAuthServer(mockPort) {
  return new Promise((resolve, reject) => {
    const mockServer = http.createServer((req, res) => {
      const cookie = String(req.headers.cookie ?? "");
      if (req.url === "/api/v1/me") {
        if (cookie.includes("studybuddy_auth_token=valid-user-token")) {
          res.writeHead(200, { "Content-Type": "application/json" });
          res.end(
            JSON.stringify({
              user: {
                id: 1,
                name: "Budi Student",
                email: "budi@example.com",
                role: "user",
                account_status: "active",
              },
            })
          );
          return;
        }
        if (cookie.includes("studybuddy_auth_token=valid-admin-token")) {
          res.writeHead(200, { "Content-Type": "application/json" });
          res.end(
            JSON.stringify({
              user: {
                id: 2,
                name: "Admin StudyBuddy",
                email: "admin@studybuddy.test",
                role: "admin",
                account_status: "active",
              },
            })
          );
          return;
        }
        res.writeHead(401, { "Content-Type": "application/json" });
        res.end(JSON.stringify({ message: "Unauthenticated." }));
        return;
      }
      res.writeHead(404, { "Content-Type": "application/json" });
      res.end(JSON.stringify({ message: "Not found" }));
    });
    mockServer.on("error", reject);
    mockServer.listen(mockPort, "127.0.0.1", () => resolve(mockServer));
  });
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
  const port = portArg ? Number(portArg.split("=")[1]) : 3217;
  const mockPort = port + 100;

  const mockServer = await startMockAuthServer(mockPort);
  const nextBin = path.join(frontendDir, "node_modules", "next", "dist", "bin", "next");
  const server = spawn(process.execPath, [nextBin, "start", "-p", String(port)], {
    cwd: frontendDir,
    env: {
      ...process.env,
      INTERNAL_API_URL: `http://127.0.0.1:${mockPort}/api/v1`,
    },
    stdio: ["ignore", "pipe", "pipe"],
  });

  try {
    await waitForServer(port);

    const publicRoutes = {};
    for (const route of ["/", "/login", "/register"]) {
      const res = await fetchRoute(port, route);
      publicRoutes[route] = {
        status: res.status,
        hasContent: res.body.length > 200,
      };
    }

    const unauthProtected = {};
    for (const route of [
      "/dashboard",
      "/dashboard/groups",
      "/dashboard/materials",
      "/admin",
      "/admin/users",
    ]) {
      const first = await fetchRoute(port, route);
      const followPath = first.location
        ? first.location.replace(/^https?:\/\/[^/]+/i, "")
        : null;
      const followed = followPath ? await fetchRoute(port, followPath) : null;
      unauthProtected[route] = {
        initialStatus: first.status,
        location: first.location,
        followedStatus: followed?.status ?? 0,
      };
    }

    const authDeepLinks = {};
    for (const route of ["/dashboard", "/dashboard/groups", "/dashboard/materials"]) {
      const res = await fetchRoute(port, route, "studybuddy_auth_token=valid-user-token");
      authDeepLinks[route] = {
        status: res.status,
        hasContent: res.body.length > 200,
      };
    }
    for (const route of ["/admin", "/admin/users"]) {
      const res = await fetchRoute(port, route, "studybuddy_auth_token=valid-admin-token");
      authDeepLinks[route] = {
        status: res.status,
        hasContent: res.body.length > 200,
      };
    }

    const notFoundRes = await fetchRoute(port, "/halaman-tidak-ditemukan-404");
    const notFound = {
      status: notFoundRes.status,
      hasCustomMarkup: notFoundRes.body.includes("Halaman Tidak Ditemukan"),
    };

    const report = {
      publicRoutes,
      unauthProtected,
      authDeepLinks,
      notFound,
    };

    if (jsonOutput) {
      console.log(JSON.stringify(report, null, 2));
    } else {
      console.log("=== Public Deep Links ===");
      for (const [r, d] of Object.entries(publicRoutes)) {
        console.log(`  ${r}: HTTP ${d.status} (content=${d.hasContent})`);
      }
      console.log("=== Unauthenticated Protected Deep Links (307 -> /login 200) ===");
      for (const [r, d] of Object.entries(unauthProtected)) {
        console.log(`  ${r}: HTTP ${d.initialStatus} -> ${d.location} (follow HTTP ${d.followedStatus})`);
      }
      console.log("=== Authenticated Protected Deep Links (200 OK) ===");
      for (const [r, d] of Object.entries(authDeepLinks)) {
        console.log(`  ${r}: HTTP ${d.status} (content=${d.hasContent})`);
      }
      console.log("=== Custom 404 Not Found ===");
      console.log(
        `  /halaman-tidak-ditemukan-404: HTTP ${notFound.status} (customMarkup=${notFound.hasCustomMarkup})`
      );
    }
  } finally {
    server.kill();
    mockServer.close();
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
