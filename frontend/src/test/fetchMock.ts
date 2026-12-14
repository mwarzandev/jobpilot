import { vi } from "vitest";

/** Replies to fetch() calls in order. Each reply is [status, json body]. */
export function mockFetch(...replies: [number, unknown][]) {
  const queue = [...replies];
  const fn = vi.fn(async () => {
    const [status, body] = queue.shift() ?? [500, { message: "No more mocked replies" }];
    return new Response(status === 204 ? null : JSON.stringify(body), {
      status,
      headers: { "Content-Type": "application/json" },
    });
  });
  vi.stubGlobal("fetch", fn);
  return fn;
}

/** The URL and parsed init of the n-th fetch call. */
export function call(fn: ReturnType<typeof mockFetch>, n: number) {
  const [url, init] = fn.mock.calls[n] as unknown as [string, RequestInit];
  return { url, init, headers: (init.headers ?? {}) as Record<string, string>, body: init.body ? JSON.parse(init.body as string) : undefined };
}
