import path from "node:path";
import { fileURLToPath } from "node:url";
import { defineConfig } from "vitest/config";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

export default defineConfig({
  resolve: {
    alias: {
      "@": path.resolve(__dirname, "."),
    },
  },
  test: {
    environment: "node",
    include: ["tests/**/*.test.{ts,tsx,mjs}"],
    exclude: ["node_modules", ".next", "dist", "e2e/**"],
    coverage: {
      provider: "v8",
      reporter: ["text", "text-summary", "lcov", "json-summary"],
      include: [
        "lib/**/*.{ts,tsx}",
        "proxy.ts",
        "components/login/LoginClient.tsx",
        "components/register/RegisterClient.tsx",
        "components/ui/**/*.{ts,tsx}",
      ],
      exclude: [
        "**/*.d.ts",
        "lib/api/openapi.generated.ts",
        "lib/api/types.ts",
        "lib/api/index.ts",
        "lib/schemas/index.ts",
        "lib/api-fetch.ts",
        "lib/server-auth.ts",
        "tests/**",
        "e2e/**",
        "scripts/**",
      ],
      thresholds: {
        lines: 60,
        statements: 60,
        functions: 60,
        branches: 60,
        "lib/api/**": {
          lines: 80,
          statements: 80,
          functions: 80,
        },
        "lib/schemas/**": {
          lines: 80,
          statements: 80,
          functions: 80,
        },
        "lib/security/**": {
          lines: 80,
          statements: 80,
          functions: 80,
        },
      },
    },
  },
});
