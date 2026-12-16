// Private server-to-server session storage bridge for KRAHILA Shoes.
// verify_jwt is disabled because this function performs its own high-entropy
// shared-secret authentication before using Supabase's server-side secret key.

const EXPECTED_TOKEN_SHA256S = [
  "a749c608481cfcc03ec0a23e21087038e8ac9bf7efb7f75da404b101c16d804d",
  "0063a47ced138809ab1d1606a58d8625547510fde43ddb2966a1b8ff443d0751",
] as const;
const TABLE_URL = "/rest/v1/php_sessions";

function json(data: unknown, status = 200): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json", "Cache-Control": "no-store" },
  });
}

function constantTimeHexEquals(a: string, b: string): boolean {
  if (a.length !== b.length) return false;
  let mismatch = 0;
  for (let i = 0; i < a.length; i++) mismatch |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return mismatch === 0;
}

async function sha256Hex(value: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(value));
  return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, "0")).join("");
}

function validSessionId(value: unknown): value is string {
  return typeof value === "string" && /^[A-Za-z0-9,-]{1,128}$/.test(value);
}

Deno.serve(async (request: Request): Promise<Response> => {
  if (request.method !== "POST") return json({ error: "Method not allowed" }, 405);

  const suppliedToken = request.headers.get("x-krahila-session-key") ?? "";
  if (suppliedToken.length !== 64) return json({ error: "Unauthorized" }, 401);

  const suppliedHash = await sha256Hex(suppliedToken);
  if (!EXPECTED_TOKEN_SHA256S.some((expectedHash) => constantTimeHexEquals(suppliedHash, expectedHash))) {
    return json({ error: "Unauthorized" }, 401);
  }

  const rawBody = await request.text();
  if (rawBody.length > 1_048_576) return json({ error: "Request too large" }, 413);

  let body: Record<string, unknown>;
  try {
    body = JSON.parse(rawBody);
  } catch {
    return json({ error: "Invalid JSON" }, 400);
  }

  const baseUrl = Deno.env.get("SUPABASE_URL");
  const secretKeysValue = Deno.env.get("SUPABASE_SECRET_KEYS");
  if (!baseUrl || !secretKeysValue) {
    console.error("KRAHILA session bridge is missing Supabase default secret configuration.");
    return json({ error: "Session storage unavailable" }, 503);
  }

  let secretKeys: Record<string, string>;
  try {
    secretKeys = JSON.parse(secretKeysValue);
  } catch {
    console.error("KRAHILA session bridge received invalid Supabase secret-key configuration.");
    return json({ error: "Session storage unavailable" }, 503);
  }

  const apiKey = secretKeys.default;
  if (typeof apiKey !== "string" || apiKey.length === 0) {
    console.error("KRAHILA session bridge could not find the default Supabase secret key.");
    return json({ error: "Session storage unavailable" }, 503);
  }

  const headers = new Headers({ "apikey": apiKey, "Accept": "application/json" });
  // Legacy service-role JWTs require Authorization as well. New sb_secret_
  // API keys are passed as apikey only and are never treated as JWTs.
  if (!apiKey.startsWith("sb_secret_")) headers.set("Authorization", "Bearer " + apiKey);

  const endpoint = new URL(TABLE_URL, baseUrl);
  const now = new Date().toISOString();
  const operation = body.operation;

  if (operation === "read" || operation === "validate" || operation === "destroy") {
    if (!validSessionId(body.session_id)) return json({ error: "Invalid session id" }, 400);
    endpoint.searchParams.set("session_id", "eq." + body.session_id);

    if (operation === "read") {
      endpoint.searchParams.set("expires_at", "gt." + now);
      endpoint.searchParams.set("select", "session_data");
      endpoint.searchParams.set("limit", "1");
      try {
        const response = await fetch(endpoint, { method: "GET", headers });
        if (!response.ok) {
          console.error("KRAHILA session read failed with HTTP", response.status);
          return json({ error: "Session storage unavailable" }, 502);
        }
        const rows = await response.json();
        return json({ data: Array.isArray(rows) ? rows : [] });
      } catch {
        return json({ error: "Session storage unavailable" }, 502);
      }
    }

    if (operation === "validate") {
      endpoint.searchParams.set("expires_at", "gt." + now);
      endpoint.searchParams.set("select", "session_id");
      endpoint.searchParams.set("limit", "1");
      try {
        const response = await fetch(endpoint, { method: "GET", headers });
        if (!response.ok) {
          console.error("KRAHILA session validation failed with HTTP", response.status);
          return json({ error: "Session storage unavailable" }, 502);
        }
        const rows = await response.json();
        return json({ data: Array.isArray(rows) ? rows : [] });
      } catch {
        return json({ error: "Session storage unavailable" }, 502);
      }
    }

    headers.set("Prefer", "return=minimal");
    try {
      const response = await fetch(endpoint, { method: "DELETE", headers });
      if (!response.ok) {
        console.error("KRAHILA session destroy failed with HTTP", response.status);
        return json({ error: "Session storage unavailable" }, 502);
      }
      return json({ data: [] });
    } catch {
      return json({ error: "Session storage unavailable" }, 502);
    }
  }

  if (operation === "write") {
    if (
      !validSessionId(body.session_id) ||
      typeof body.session_data !== "string" ||
      body.session_data.length > 1_000_000 ||
      typeof body.expires_at !== "string" || Number.isNaN(Date.parse(body.expires_at)) ||
      typeof body.updated_at !== "string" || Number.isNaN(Date.parse(body.updated_at))
    ) return json({ error: "Invalid session payload" }, 400);

    headers.set("Content-Type", "application/json");
    headers.set("Prefer", "resolution=merge-duplicates,return=minimal");
    try {
      const response = await fetch(new URL(TABLE_URL + "?on_conflict=session_id", baseUrl), {
        method: "POST",
        headers,
        body: JSON.stringify([{
          session_id: body.session_id,
          session_data: body.session_data,
          expires_at: body.expires_at,
          updated_at: body.updated_at,
        }]),
      });
      if (!response.ok) {
        console.error("KRAHILA session write failed with HTTP", response.status);
        return json({ error: "Session storage unavailable" }, 502);
      }
      return json({ data: [] });
    } catch {
      return json({ error: "Session storage unavailable" }, 502);
    }
  }

  if (operation === "gc") {
    endpoint.searchParams.set("expires_at", "lt." + now);
    headers.set("Prefer", "return=representation");
    try {
      const response = await fetch(endpoint, { method: "DELETE", headers });
      if (!response.ok) {
        console.error("KRAHILA session cleanup failed with HTTP", response.status);
        return json({ error: "Session storage unavailable" }, 502);
      }
      const rows = await response.json();
      return json({ data: Array.isArray(rows) ? rows : [] });
    } catch {
      return json({ error: "Session storage unavailable" }, 502);
    }
  }

  return json({ error: "Unsupported operation" }, 400);
});
