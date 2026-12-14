import { afterEach, describe, expect, it, vi } from "vitest";
import { api, ApiError, apiPage, getToken, runTask, setToken, UNAUTHORIZED_EVENT, type AiTask } from "./api";
import { call, mockFetch } from "@/test/fetchMock";

afterEach(() => vi.unstubAllGlobals());

const task = (patch: Partial<AiTask>): AiTask => ({
  id: "t1", type: "analyze", status: "queued", progress: 0, message: null, result: null, error: null, ...patch,
});

describe("api()", () => {
  it("sends the saved token and returns data", async () => {
    setToken("abc123");
    const fetch = mockFetch([200, { data: { id: 1 } }]);

    await expect(api("/me")).resolves.toEqual({ id: 1 });
    expect(call(fetch, 0).headers.Authorization).toBe("Bearer abc123");
    expect(call(fetch, 0).headers.Accept).toBe("application/json");
  });

  it("shows the first Laravel validation error", async () => {
    mockFetch([422, { message: "The given data was invalid.", errors: { email: ["Email is taken."] } }]);

    const error = (await api("/register", { method: "POST" }).catch((e) => e)) as ApiError;
    expect(error).toBeInstanceOf(ApiError);
    expect(error.message).toBe("Email is taken.");
    expect(error.errors.email).toEqual(["Email is taken."]);
  });

  it("logs out on 401", async () => {
    setToken("expired");
    const listener = vi.fn();
    window.addEventListener(UNAUTHORIZED_EVENT, listener);
    mockFetch([401, { message: "Unauthenticated." }]);

    await expect(api("/jobs")).rejects.toMatchObject({ status: 401 });
    expect(getToken()).toBeNull();
    expect(listener).toHaveBeenCalledOnce();
    window.removeEventListener(UNAUTHORIZED_EVENT, listener);
  });

  it("passes on the rate limit message and wait time", async () => {
    mockFetch([429, { message: "Too many AI requests. Please wait 42 seconds and try again.", retry_after: 42 }]);

    await expect(api("/jobs", { method: "POST" })).rejects.toMatchObject({
      status: 429,
      retryAfter: 42,
      message: "Too many AI requests. Please wait 42 seconds and try again.",
    });
  });

  it("gives a clear message when the server is down", async () => {
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("Failed to fetch")));
    await expect(api("/jobs")).rejects.toMatchObject({ status: 0, message: expect.stringContaining("Cannot reach the server") });
  });
});

describe("apiPage()", () => {
  it("returns data and pagination meta", async () => {
    mockFetch([200, { data: [{ id: 1 }], meta: { current_page: 2, last_page: 3, per_page: 1, total: 3 } }]);

    const page = await apiPage("/jobs?page=2");
    expect(page.data).toHaveLength(1);
    expect(page.meta.last_page).toBe(3);
  });
});

describe("runTask()", () => {
  it("polls until the task is done and reports progress", async () => {
    const fetch = mockFetch(
      [202, { data: task({ status: "queued" }) }],
      [200, { data: task({ status: "running", progress: 40, message: "Writing" }) }],
      [200, { data: task({ status: "done", progress: 100, result: { application: { id: 7 } } }) }],
    );
    const progress = vi.fn();

    const result = await runTask<{ application: { id: number } }>("/jobs/1/analyze", {}, { onProgress: progress, interval: 1 });

    expect(result.application.id).toBe(7);
    expect(progress.mock.calls.map(([t]) => t.progress)).toEqual([0, 40, 100]);
    expect(call(fetch, 0).init.method).toBe("POST");
    expect(call(fetch, 1).url).toContain("/tasks/t1");
  });

  it("returns at once when the queue is sync", async () => {
    const fetch = mockFetch([202, { data: task({ status: "done", progress: 100, result: { ok: true } }) }]);

    await expect(runTask("/jobs", {}, { interval: 1 })).resolves.toEqual({ ok: true });
    expect(fetch).toHaveBeenCalledOnce();
  });

  it("throws the task error when it fails", async () => {
    mockFetch(
      [202, { data: task({ status: "running" }) }],
      [200, { data: task({ status: "failed", error: "Gemini is busy right now." }) }],
    );

    await expect(runTask("/jobs", {}, { interval: 1 })).rejects.toThrow("Gemini is busy right now.");
  });

  it("stops waiting after the timeout", async () => {
    mockFetch([202, { data: task({ status: "queued" }) }], [200, { data: task({ status: "queued" }) }]);

    await expect(runTask("/jobs", {}, { interval: 5, timeout: 1 })).rejects.toThrow(/queue worker/);
  });
});
