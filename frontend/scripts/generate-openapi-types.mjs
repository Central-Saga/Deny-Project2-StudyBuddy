import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import yaml from 'js-yaml';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const FRONTEND_ROOT = path.resolve(__dirname, '..');
const OPENAPI_PATH = path.resolve(FRONTEND_ROOT, '..', 'docs', 'openapi.yaml');
const OUTPUT_PATH = path.resolve(FRONTEND_ROOT, 'lib', 'api', 'openapi.generated.ts');

function schemaToTs(schema, indent = '  ') {
  if (!schema || typeof schema !== 'object') {
    return 'unknown';
  }

  if (typeof schema.$ref === 'string') {
    const match = schema.$ref.match(/^#\/components\/schemas\/([A-Za-z0-9_]+)$/);
    if (!match) {
      throw new Error(`Unsupported $ref: ${schema.$ref}`);
    }
    const base = `OpenApiSchemas['${match[1]}']`;
    return schema.nullable ? `${base} | null` : base;
  }

  let tsType = 'unknown';

  if (Array.isArray(schema.enum) && schema.enum.length > 0) {
    tsType = schema.enum.map((v) => JSON.stringify(v)).join(' | ');
  } else if (schema.type === 'string') {
    tsType = 'string';
  } else if (schema.type === 'integer' || schema.type === 'number') {
    tsType = 'number';
  } else if (schema.type === 'boolean') {
    tsType = 'boolean';
  } else if (schema.type === 'array') {
    const itemType = schemaToTs(schema.items, indent);
    tsType = `Array<${itemType}>`;
  } else if (schema.type === 'object') {
    if (schema.properties && typeof schema.properties === 'object') {
      const required = new Set(Array.isArray(schema.required) ? schema.required : []);
      const lines = Object.entries(schema.properties).map(([key, propSchema]) => {
        const optionalMark = required.has(key) ? '' : '?';
        const propType = schemaToTs(propSchema, `${indent}  `);
        return `${indent}  ${key}${optionalMark}: ${propType};`;
      });
      tsType = `{\n${lines.join('\n')}\n${indent}}`;
    } else if (schema.additionalProperties && typeof schema.additionalProperties === 'object') {
      tsType = `Record<string, ${schemaToTs(schema.additionalProperties, indent)}>`;
    } else {
      tsType = 'Record<string, unknown>';
    }
  }

  return schema.nullable ? `${tsType} | null` : tsType;
}

export function generateOpenApiTypesSource(openApiPath = OPENAPI_PATH) {
  const raw = readFileSync(openApiPath, 'utf8');
  const doc = yaml.load(raw);

  if (!doc || typeof doc !== 'object' || !doc.components || !doc.components.schemas) {
    throw new Error('Invalid OpenAPI document: missing components.schemas');
  }

  const schemaEntries = Object.entries(doc.components.schemas).map(
    ([name, schema]) => `  ${name}: ${schemaToTs(schema, '  ')};`
  );

  const pathEntries = Object.entries(doc.paths || {}).map(([routePath, methods]) => {
    const methodList = Object.keys(methods || {})
      .map((m) => `'${m.toUpperCase()}'`)
      .join(' | ');
    return `  '${routePath}': ${methodList || 'never'};`;
  });

  return [
    '/**',
    ' * AUTO-GENERATED from docs/openapi.yaml by frontend/scripts/generate-openapi-types.mjs.',
    ' * Do not edit manually. Run `npm --prefix frontend run openapi:types` to regenerate.',
    ' */',
    '',
    'export interface OpenApiSchemas {',
    ...schemaEntries,
    '}',
    '',
    'export interface OpenApiPaths {',
    ...pathEntries,
    '}',
    '',
    'export type OpenApiSchemaName = keyof OpenApiSchemas;',
    'export type OpenApiPath = keyof OpenApiPaths;',
    '',
  ].join('\n');
}

if (process.argv[1] && path.resolve(process.argv[1]) === __filename) {
  const generated = generateOpenApiTypesSource();
  if (process.argv.includes('--stdout')) {
    process.stdout.write(generated);
  } else {
    writeFileSync(OUTPUT_PATH, generated, 'utf8');
    console.log(`Generated ${path.relative(FRONTEND_ROOT, OUTPUT_PATH)}`);
  }
}
