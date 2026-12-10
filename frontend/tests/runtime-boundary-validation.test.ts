import { readdirSync, readFileSync, statSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { afterEach, describe, expect, it } from "vitest";
import { apiFetchJson } from "@/lib/api-fetch";
import { parsePublicEnv } from "@/lib/env";
import {
  ApiResponseValidationError,
  parseApiPayload,
  quizSchema,
  studyGroupEnvelopeSchema,
  studySessionEnvelopeSchema,
  tutoringRequestSchema,
  tutorProfileSchema,
  userSchema,
} from "@/lib/schemas";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");
const originalFetch = globalThis.fetch;

function collectSourceFiles(dir: string): string[] {
  const results: string[] = [];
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

afterEach(() => {
  globalThis.fetch = originalFetch;
});

describe("Runtime boundary validation audit (Issue #111)", () => {
  it("static audit: zod is installed and 100% of API JSON boundaries validate via lib/schemas", () => {
    const pkg = JSON.parse(
      readFileSync(path.join(frontendDir, "package.json"), "utf8")
    ) as { dependencies?: Record<string, string> };

    expect(typeof pkg.dependencies?.zod).toBe("string");

    const sourceRoots = ["app", "components", "hooks", "lib"].map((dir) =>
      path.join(frontendDir, dir)
    );
    const allFiles = sourceRoots.flatMap(collectSourceFiles);

    const rawJsonViolations: string[] = [];
    const schemaConsumers: string[] = [];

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

    expect(rawJsonViolations).toEqual([]);
    expect(schemaConsumers.length).toBeGreaterThanOrEqual(25);
  });

  it("runtime validation accepts valid StudyBuddy domain payloads and env config", () => {
    const parsedEnv = parsePublicEnv({
      NEXT_PUBLIC_API_URL: "/api/v1",
      NEXT_PUBLIC_BACKEND_ORIGIN: "http://localhost:8000",
      NEXT_PUBLIC_SITE_URL: "http://localhost:3000",
    });
    expect(parsedEnv.NEXT_PUBLIC_API_URL).toBe("/api/v1");

    const user = parseApiPayload(userSchema, {
      id: 1,
      name: "Dina Mahasiswa",
      email: "dina@example.com",
      role: "user",
      account_status: "active",
    });
    expect(user.id).toBe(1);
    expect(user.role).toBe("user");

    const groupEnvelope = parseApiPayload(studyGroupEnvelopeSchema, {
      message: "Grup ditemukan.",
      data: {
        id: 10,
        name: "Algoritma Lanjut",
        max_members: 20,
        is_private: false,
      },
    });
    expect(groupEnvelope.data.id).toBe(10);

    const sessionEnvelope = parseApiPayload(studySessionEnvelopeSchema, {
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
    });
    expect(sessionEnvelope.data.duration_minutes).toBe(90);

    const tutor = parseApiPayload(tutorProfileSchema, {
      id: 3,
      user_id: 1,
      hourly_rate: 50000,
      status: "active",
      format_online: true,
      format_offline: false,
    });
    expect(tutor.hourly_rate).toBe(50000);

    const tutoringReq = parseApiPayload(tutoringRequestSchema, {
      id: 7,
      topic: "Basis Data",
      scheduled_at: "2026-12-21 10:00:00",
      duration_minutes: 60,
      status: "pending",
    });
    expect(tutoringReq.status).toBe("pending");

    const quiz = parseApiPayload(quizSchema, {
      id: 4,
      title: "Kuis Struktur Data",
      duration_minutes: 30,
      max_attempts: 3,
      pass_score: 70,
    });
    expect(quiz.pass_score).toBe(70);
  });

  it("runtime validation deterministically rejects corrupted payloads with ApiResponseValidationError", () => {
    expect(() =>
      parseApiPayload(
        userSchema,
        {
          id: "not-a-number",
          name: "Corrupt User",
          email: "bad@example.com",
          role: "superadmin",
          account_status: "active",
        },
        { endpoint: "/me", status: 200 }
      )
    ).toThrow(ApiResponseValidationError);

    expect(() =>
      parseApiPayload(studySessionEnvelopeSchema, {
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
      })
    ).toThrow(ApiResponseValidationError);

    expect(() => parseApiPayload(studyGroupEnvelopeSchema, null)).toThrow(
      ApiResponseValidationError
    );
  });

  it("apiFetchJson integration validates mocked fetch responses and rejects malformed JSON payloads", async () => {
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

    const okResult = await apiFetchJson(
      "http://localhost/api/v1/groups/42",
      studyGroupEnvelopeSchema
    );
    expect(okResult.response.status).toBe(200);
    expect(okResult.data.data.id).toBe(42);
    expect(okResult.data.data.name).toBe("Grup Valid");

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

    await expect(
      apiFetchJson(
        "http://localhost/api/v1/groups/42",
        studyGroupEnvelopeSchema
      )
    ).rejects.toThrow(ApiResponseValidationError);
  });
});
