import assert from "node:assert/strict";
import {
  mkdtempSync,
  readdirSync,
  readFileSync,
  rmSync,
  statSync,
  writeFileSync,
} from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";
import ts from "typescript";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

function collectSourceFiles(dir) {
  const results = [];
  if (!statSync(dir, { throwIfNoEntry: false })) {
    return results;
  }

  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...collectSourceFiles(fullPath));
    } else if (entry.isFile() && /\.(ts|tsx)$/.test(entry.name)) {
      results.push(fullPath);
    }
  }

  return results;
}

function loadTranspiledFrontendModules() {
  const tempDir = mkdtempSync(path.join(frontendDir, ".tmp-zod-test-"));
  const filesToTranspile = [
    ["lib/env.ts", "env.mjs"],
    ["lib/schemas/common.ts", "common.mjs"],
    ["lib/schemas/domain.ts", "domain.mjs"],
    ["lib/schemas/index.ts", "schemas.mjs"],
    ["lib/api-fetch.ts", "api-fetch.mjs"],
  ];

  const rewriteSpecifiers = (code) =>
    code
      .replace(/from\s+['"]@\/lib\/env['"]/g, 'from "./env.mjs"')
      .replace(/from\s+['"]@\/lib\/schemas['"]/g, 'from "./schemas.mjs"')
      .replace(/from\s+['"]\.\/common['"]/g, 'from "./common.mjs"')
      .replace(/from\s+['"]\.\/domain['"]/g, 'from "./domain.mjs"');

  for (const [relativeSrc, outName] of filesToTranspile) {
    const srcPath = path.join(frontendDir, relativeSrc);
    const sourceText = readFileSync(srcPath, "utf8");
    const transpiled = ts.transpileModule(sourceText, {
      compilerOptions: {
        module: ts.ModuleKind.ESNext,
        target: ts.ScriptTarget.ES2022,
        esModuleInterop: true,
      },
      fileName: srcPath,
    });

    const rewritten = rewriteSpecifiers(transpiled.outputText);
    writeFileSync(path.join(tempDir, outName), rewritten, "utf8");
  }

  // Write package.json so Node resolves bare imports (zod) from frontend/node_modules
  writeFileSync(
    path.join(tempDir, "package.json"),
    JSON.stringify({ type: "module" }),
    "utf8"
  );

  return {
    tempDir,
    async importModules() {
      const common = await import(
        pathToFileURL(path.join(tempDir, "common.mjs")).href
      );
      const domain = await import(
        pathToFileURL(path.join(tempDir, "domain.mjs")).href
      );
      const env = await import(
        pathToFileURL(path.join(tempDir, "env.mjs")).href
      );
      const apiFetchModule = await import(
        pathToFileURL(path.join(tempDir, "api-fetch.mjs")).href
      );

      return { common, domain, env, apiFetchModule };
    },
    cleanup() {
      rmSync(tempDir, { recursive: true, force: true });
    },
  };
}

test("static audit: zod is installed and 100% of API JSON boundaries validate via lib/schemas", () => {
  const pkg = JSON.parse(
    readFileSync(path.join(frontendDir, "package.json"), "utf8")
  );
  assert.ok(
    pkg.dependencies && typeof pkg.dependencies.zod === "string",
    "zod must be listed in frontend/package.json dependencies"
  );

  const sourceRoots = ["app", "components", "hooks", "lib"].map((dir) =>
    path.join(frontendDir, dir)
  );
  const allFiles = sourceRoots.flatMap(collectSourceFiles);

  const rawJsonViolations = [];
  const schemaConsumers = [];

  for (const filePath of allFiles) {
    const relativePath = path
      .relative(frontendDir, filePath)
      .replace(/\\/g, "/");
    const content = readFileSync(filePath, "utf8");

    if (
      relativePath !== "lib/schemas/common.ts" &&
      /\.json\s*\(/.test(content)
    ) {
      rawJsonViolations.push(relativePath);
    }

    if (content.includes("@/lib/schemas") || content.includes("from 'zod'")) {
      schemaConsumers.push(relativePath);
    }
  }

  assert.deepEqual(
    rawJsonViolations,
    [],
    `Found unvalidated .json() calls outside lib/schemas/common.ts: ${rawJsonViolations.join(", ")}`
  );
  assert.ok(
    schemaConsumers.length >= 25,
    `Expected at least 25 frontend boundary files using Zod schemas, found ${schemaConsumers.length}`
  );
});

test("runtime validation accepts valid StudyBuddy domain payloads and env config", async () => {
  const loader = loadTranspiledFrontendModules();

  try {
    const { common, domain, env } = await loader.importModules();

    const parsedEnv = env.parsePublicEnv({
      NEXT_PUBLIC_API_URL: "/api/v1",
      NEXT_PUBLIC_BACKEND_ORIGIN: "http://localhost:8000",
      NEXT_PUBLIC_SITE_URL: "http://localhost:3000",
    });
    assert.equal(parsedEnv.NEXT_PUBLIC_API_URL, "/api/v1");

    const user = common.parseApiPayload(domain.userSchema, {
      id: 1,
      name: "Dina Mahasiswa",
      email: "dina@example.com",
      role: "user",
      account_status: "active",
    });
    assert.equal(user.id, 1);
    assert.equal(user.role, "user");

    const groupEnvelope = common.parseApiPayload(
      domain.studyGroupEnvelopeSchema,
      {
        message: "Grup ditemukan.",
        data: {
          id: 10,
          name: "Algoritma Lanjut",
          max_members: 20,
          is_private: false,
        },
      }
    );
    assert.equal(groupEnvelope.data.id, 10);

    const sessionEnvelope = common.parseApiPayload(
      domain.studySessionEnvelopeSchema,
      {
        data: {
          id: 5,
          host_id: 1,
          study_group_id: 10,
          subject_id: 2,
          title: "Latihan UAS",
          max_participants: 15,
          scheduled_at: "2026-12-20 19:00:00",
          duration_minutes: 90,
          status: "scheduled",
        },
      }
    );
    assert.equal(sessionEnvelope.data.duration_minutes, 90);

    const tutor = common.parseApiPayload(domain.tutorProfileSchema, {
      id: 3,
      user_id: 1,
      hourly_rate: 50000,
      status: "active",
      format_online: true,
      format_offline: false,
    });
    assert.equal(tutor.hourly_rate, 50000);

    const tutoringReq = common.parseApiPayload(domain.tutoringRequestSchema, {
      id: 7,
      topic: "Basis Data",
      scheduled_at: "2026-12-21 10:00:00",
      duration_minutes: 60,
      status: "pending",
    });
    assert.equal(tutoringReq.status, "pending");

    const quiz = common.parseApiPayload(domain.quizSchema, {
      id: 4,
      title: "Kuis Struktur Data",
      duration_minutes: 30,
      max_attempts: 3,
      pass_score: 70,
    });
    assert.equal(quiz.pass_score, 70);
  } finally {
    loader.cleanup();
  }
});

test("runtime validation deterministically rejects corrupted payloads with ApiResponseValidationError", async () => {
  const loader = loadTranspiledFrontendModules();

  try {
    const { common, domain } = await loader.importModules();

    assert.throws(
      () =>
        common.parseApiPayload(
          domain.userSchema,
          {
            id: "not-a-number",
            name: "Corrupt User",
            email: "bad@example.com",
            role: "superadmin",
            account_status: "active",
          },
          { endpoint: "/me", status: 200 }
        ),
      (error) => {
        assert.equal(error.name, "ApiResponseValidationError");
        assert.ok(Array.isArray(error.issues) && error.issues.length > 0);
        assert.equal(error.endpoint, "/me");
        return true;
      }
    );

    assert.throws(
      () =>
        common.parseApiPayload(domain.studySessionEnvelopeSchema, {
          data: {
            id: 5,
            host_id: 1,
            study_group_id: 10,
            subject_id: 2,
            title: "Sesi Rusak",
            max_participants: "sepuluh",
            scheduled_at: "2026-12-20 19:00:00",
            duration_minutes: 60,
            status: "unknown_status",
          },
        }),
      (error) => error.name === "ApiResponseValidationError"
    );

    assert.throws(
      () => common.parseApiPayload(domain.studyGroupEnvelopeSchema, null),
      (error) => error.name === "ApiResponseValidationError"
    );
  } finally {
    loader.cleanup();
  }
});

test("apiFetchJson integration validates mocked fetch responses and rejects malformed JSON payloads", async () => {
  const loader = loadTranspiledFrontendModules();
  const originalFetch = globalThis.fetch;

  try {
    const { domain, apiFetchModule } = await loader.importModules();

    globalThis.fetch = async () =>
      new Response(
        JSON.stringify({
          data: {
            id: 42,
            name: "Grup Valid",
            max_members: 12,
          },
        }),
        {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }
      );

    const okResult = await apiFetchModule.apiFetchJson(
      "http://localhost/api/v1/groups/42",
      domain.studyGroupEnvelopeSchema
    );
    assert.equal(okResult.response.status, 200);
    assert.equal(okResult.data.data.id, 42);
    assert.equal(okResult.data.data.name, "Grup Valid");

    globalThis.fetch = async () =>
      new Response(
        JSON.stringify({
          data: {
            id: "corrupt-id",
            name: 12345,
          },
        }),
        {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }
      );

    await assert.rejects(
      () =>
        apiFetchModule.apiFetchJson(
          "http://localhost/api/v1/groups/42",
          domain.studyGroupEnvelopeSchema
        ),
      (error) => {
        assert.equal(error.name, "ApiResponseValidationError");
        assert.equal(error.status, 200);
        assert.ok(error.issues.length > 0);
        return true;
      }
    );
  } finally {
    globalThis.fetch = originalFetch;
    loader.cleanup();
  }
});
