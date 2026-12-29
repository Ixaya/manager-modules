/**
 * Contract suite of the Atenda v1 module API.
 *
 * One case per operation documented in docs/api/atenda-v1/openapi.yaml: the real
 * endpoint is called over HTTP and the body is validated against the schema the
 * document declares (no hand-written expectations of field lists). Then the
 * envelope rules that no schema can express: pagination, the negative controls and
 * the promise that no credential is ever serialised.
 *
 *   ATENDA_API_KEY=...        required, key of a tenant member
 *   ATENDA_BASE_URL=...       default http://127.0.0.1:8097
 *   ATENDA_API_KEY_NO_TENANT  optional, key of a caller with no atenda_account (403 case)
 *   ATENDA_OPENAPI=...        default ../../docs/api/atenda-v1/openapi.yaml
 *
 * Exit code 0 only when every case passes.
 */
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import Ajv2020 from 'ajv/dist/2020.js';
import { parse as parseYaml } from 'yaml';

const HERE = dirname(fileURLToPath(import.meta.url));
const OPENAPI = resolve(HERE, process.env.ATENDA_OPENAPI ?? '../../docs/api/atenda-v1/openapi.yaml');
const BASE_URL = (process.env.ATENDA_BASE_URL ?? 'http://127.0.0.1:8097').replace(/\/$/, '');
const KEY = process.env.ATENDA_API_KEY;
const KEY_NO_TENANT = process.env.ATENDA_API_KEY_NO_TENANT;

if (!KEY) {
  console.error('ATENDA_API_KEY is required (key of a member of the fixture tenant)');
  process.exit(2);
}

const doc = parseYaml(readFileSync(OPENAPI, 'utf8'));
const ajv = new Ajv2020({ strict: false, allErrors: true });
ajv.addSchema(doc, 'doc');

const failures = [];
const passed = [];

/** Marker the fixture writes into the encrypted credential column (tests/contract/fixture.sql). */
const CANARY = 'CONTRACT-LEAK-CANARY';

function fail(name, message) {
  failures.push(`${name}: ${message}`);
  console.log(`FAIL  ${name}  ${message}`);
}

function pass(name) {
  passed.push(name);
  console.log(`ok    ${name}`);
}

/** Every property name that must never appear in a response body. */
const FORBIDDEN_KEYS = /^(password|passwd|secret|client_secret|credentials_ciphertext|api_key|token|access_token|refresh_token)$/i;

function scanForSecrets(value, path = '$') {
  if (Array.isArray(value)) {
    value.forEach((item, index) => scanForSecrets(item, `${path}[${index}]`));
    return;
  }
  if (value && typeof value === 'object') {
    for (const [key, inner] of Object.entries(value)) {
      if (FORBIDDEN_KEYS.test(key)) {
        throw new Error(`response carries ${path}.${key}`);
      }
      scanForSecrets(inner, `${path}.${key}`);
    }
  }
}

async function call(url, apiKey) {
  const headers = apiKey === undefined ? {} : { 'X-API-KEY': apiKey };
  const response = await fetch(url, { headers });
  const text = await response.text();
  let body;
  try {
    body = JSON.parse(text);
  } catch {
    body = undefined;
  }
  if (text.includes(CANARY)) {
    failures.push(`${url}: the response carries the credential canary`);
    console.log(`FAIL  ${url}  leaked ${CANARY}`);
  }
  return { status: response.status, body, text };
}

function schemaRef(operation, statusCode) {
  const schema = operation.responses?.[statusCode]?.content?.['application/json']?.schema;
  if (!schema) {
    throw new Error(`no application/json schema for ${statusCode}`);
  }
  // Resolve through the document, so a $ref to a component is compiled as-is.
  const ref = schema.$ref;
  if (!ref) {
    return schema;
  }
  return { $ref: `doc${ref}` };
}

function describeErrors(errors) {
  return (errors ?? [])
    .slice(0, 6)
    .map((error) => `${error.instancePath || '$'} ${error.message}`)
    .join('; ');
}

// ---------------------------------------------------------------- per operation
const paths = Object.entries(doc.paths);
for (const [route, item] of paths) {
  const operation = item.get;
  const operationId = operation.operationId;
  const url = `${BASE_URL}${route}`;

  const validate = ajv.compile(schemaRef(operation, '200'));
  const { status, body, text } = await call(url, KEY);

  if (status !== 200) {
    fail(operationId, `expected 200, got ${status}: ${text.slice(0, 200)}`);
    continue;
  }
  if (!validate(body)) {
    fail(operationId, `body does not match the schema: ${describeErrors(validate.errors)}`);
    continue;
  }
  try {
    scanForSecrets(body);
  } catch (error) {
    fail(operationId, error.message);
    continue;
  }
  if (body.data.length > body.limit) {
    fail(operationId, `${body.data.length} rows for a limit of ${body.limit}`);
    continue;
  }
  if (body.total < body.data.length) {
    fail(operationId, `total ${body.total} smaller than the rows returned`);
    continue;
  }
  pass(operationId);
}

// ------------------------------------------------------------------- pagination
{
  const route = '/atenda_events/api/events';
  const url = `${BASE_URL}${route}`;
  const first = await call(`${url}?page=1&limit=1`, KEY);
  const second = await call(`${url}?page=2&limit=1`, KEY);
  const beyond = await call(`${url}?page=999&limit=1`, KEY);
  const clamped = await call(`${url}?limit=1000`, KEY);
  const garbage = await call(`${url}?limit=abc&page=0`, KEY);

  const problem =
    first.status !== 200 || second.status !== 200 || beyond.status !== 200
      ? 'a paginated call did not answer 200'
      : first.body.data.length !== 1 || second.body.data.length !== 1
        ? 'page 1 and page 2 did not each return one row'
        : first.body.data[0].id === second.body.data[0].id
          ? 'page 1 and page 2 returned the same row'
          : first.body.total !== second.body.total
            ? 'total changed between pages'
            : beyond.body.data.length !== 0 || beyond.body.total !== first.body.total
              ? 'a page beyond the last one was not an empty page with the same total'
              : clamped.body.limit !== 100
                ? `limit=1000 was not clamped to 100 (got ${clamped.body.limit})`
                : garbage.body.limit !== 50 || garbage.body.page !== 1
                  ? `garbage input did not fall back to page 1 / limit 50 (got ${garbage.body.page}/${garbage.body.limit})`
                  : null;

  if (problem) {
    fail('pagination', problem);
  } else {
    pass('pagination');
  }
}

// ---------------------------------------------------------- negative controls
{
  const url = `${BASE_URL}/atenda_events/api/events`;
  const errorSchema = ajv.compile({ $ref: 'doc#/components/schemas/Error' });
  const noKey = await call(url, undefined);
  const wrongKey = await call(url, 'not-a-valid-key');

  if (noKey.status !== 401) {
    fail('no-key', `expected 401, got ${noKey.status}`);
  } else if (!errorSchema(noKey.body)) {
    fail('no-key', `401 body is not the documented Error: ${describeErrors(errorSchema.errors)}`);
  } else {
    pass('no-key');
  }

  if (wrongKey.status !== 401) {
    fail('wrong-key', `expected 401, got ${wrongKey.status}`);
  } else {
    pass('wrong-key');
  }
}

// ------------------------------------------------------- caller with no tenant
if (KEY_NO_TENANT) {
  const name = 'no-tenant';
  const url = `${BASE_URL}/atenda_events/api/events`;
  const errorSchema = ajv.compile({ $ref: 'doc#/components/schemas/Error' });
  const response = await call(url, KEY_NO_TENANT);
  if (response.status !== 403) {
    fail(name, `expected 403, got ${response.status}: ${response.text.slice(0, 160)}`);
  } else if (!errorSchema(response.body)) {
    fail(name, `403 body is not the documented Error: ${describeErrors(errorSchema.errors)}`);
  } else if (response.body.code !== 'tenant_not_found') {
    fail(name, `403 code is ${response.body.code}, not tenant_not_found`);
  } else {
    pass(name);
  }
} else {
  console.log('skip  no-tenant  (ATENDA_API_KEY_NO_TENANT not set)');
}

// ----------------------------------------------------------------------- QR spec
{
  const { checkQrSpec } = await import('./qr.mjs');
  const result = checkQrSpec(resolve(HERE, '../../docs/api/atenda-v1/qr-boleto.md'));
  if (result.problems.length > 0) {
    fail('qr-spec', result.problems.join('; '));
  } else {
    pass(`qr-spec (${result.payload})`);
  }
}

// ---------------------------------------------------------------------- summary
console.log(`\n${passed.length} passed, ${failures.length} failed, ${paths.length} documented operation(s)`);
if (failures.length > 0) {
  console.log('\nFAIL: the API does not honour its contract');
  for (const failure of failures) {
    console.log(`  - ${failure}`);
  }
  process.exit(1);
}
console.log('PASS: every documented operation, the envelope, pagination and the QR spec match');
