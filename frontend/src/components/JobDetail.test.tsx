import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import JobDetail from "./JobDetail";
import { ToastProvider } from "./Toast";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn() }) }));

afterEach(() => vi.unstubAllGlobals());

const job = {
  id: 7,
  title: "Full Stack AI Developer",
  company: "AngleBrackets",
  location: "Lahore",
  work_mode: "hybrid",
  employment_type: null,
  salary: null,
  experience_required: null,
  skills: ["React"],
  summary: "Build AI features.",
  contact_email: null,
  source_url: null,
  raw_text: "post",
  created_at: "2026-12-14",
  application: {
    id: 3, job_post_id: 7, status: "saved", match_score: null, match_report: null,
    cover_letter: null, interview_questions: null, notes: null, applied_at: null,
  },
};

const report = {
  score: 80, verdict: "Strong fit for this role.", matching_skills: ["React"],
  missing_skills: [], strengths: [], suggestions: [],
};

const running = (id: string, message: string) => ({ data: { id, type: "x", status: "running", progress: 25, message, result: null, error: null } });
const done = (id: string, application: object) => ({ data: { id, type: "x", status: "done", progress: 100, message: "Done", result: { application }, error: null } });

/** Answers by URL, because the two AI tasks poll at the same time. */
function mockApi() {
  const fn = vi.fn(async (url: string, init?: RequestInit) => {
    const method = init?.method ?? "GET";
    const reply = (body: unknown, status = 200) =>
      new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });

    if (url.endsWith("/jobs/7") && method === "GET") return reply({ data: job });
    if (url.endsWith("/jobs/7/analyze")) return reply(running("task-a", "Comparing your resume"), 202);
    if (url.endsWith("/jobs/7/cover-letter")) return reply(running("task-b", "Writing your cover letter"), 202);
    // Each task returns a snapshot that does NOT contain the other task's result.
    if (url.endsWith("/tasks/task-a")) return reply(done("task-a", { ...job.application, match_score: 80, match_report: report }));
    if (url.endsWith("/tasks/task-b")) return reply(done("task-b", { ...job.application, cover_letter: "Dear Hiring Team, hello." }));
    return reply({ message: `Unexpected ${method} ${url}` }, 500);
  });
  vi.stubGlobal("fetch", fn);
  return fn;
}

describe("<JobDetail>", () => {
  it("runs two AI actions at once without one hiding the other", async () => {
    mockApi();
    render(
      <ToastProvider>
        <JobDetail id="7" />
      </ToastProvider>,
    );
    const user = userEvent.setup();

    await user.click(await screen.findByRole("button", { name: "Analyze my fit" }));
    await user.click(screen.getByRole("button", { name: "Write with AI" }));

    // Both progress bars show while both tasks run.
    expect(await screen.findByText("Comparing your resume")).toBeTruthy();
    expect(screen.getByText("Writing your cover letter")).toBeTruthy();
    expect(screen.getAllByRole("progressbar")).toHaveLength(2);

    // When both finish, both results stay on the page.
    await waitFor(() => expect(screen.getByText("Strong fit for this role.")).toBeTruthy(), { timeout: 4000 });
    await waitFor(() => expect(screen.getByDisplayValue("Dear Hiring Team, hello.")).toBeTruthy(), { timeout: 4000 });
    expect(screen.getByText("Strong fit for this role.")).toBeTruthy();
    expect(screen.queryAllByRole("progressbar")).toHaveLength(0);
  });

  it("keeps a failed AI action's error under its button until the next try", async () => {
    let attempt = 0;
    vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
      const reply = (body: unknown, status = 200) =>
        new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
      if (url.endsWith("/jobs/7") && (init?.method ?? "GET") === "GET") return reply({ data: job });
      if (url.endsWith("/jobs/7/analyze")) {
        attempt += 1;
        return reply(running(`task-${attempt}`, "Comparing your resume"), 202);
      }
      if (url.endsWith("/tasks/task-1")) {
        return reply({ data: { id: "task-1", type: "analyze", status: "failed", progress: 25, message: "Failed", result: null, error: "Gemini is busy right now." } });
      }
      if (url.endsWith("/tasks/task-2")) return reply(done("task-2", { ...job.application, match_score: 80, match_report: report }));
      return reply({ message: "unexpected" }, 500);
    }));

    render(
      <ToastProvider>
        <JobDetail id="7" />
      </ToastProvider>,
    );
    const user = userEvent.setup();

    await user.click(await screen.findByRole("button", { name: "Analyze my fit" }));
    await waitFor(() => expect(screen.getAllByText("Gemini is busy right now.").length).toBeGreaterThan(0), { timeout: 4000 });

    // The inline error is a plain message box, not only the toast.
    const inline = screen.getAllByText("Gemini is busy right now.").filter((el) => !el.closest("[role=alert]"));
    expect(inline.length).toBe(1);

    // Trying again clears it and shows the result.
    await user.click(screen.getByRole("button", { name: "Analyze my fit" }));
    await waitFor(() => expect(screen.getByText("Strong fit for this role.")).toBeTruthy(), { timeout: 4000 });
    expect(screen.queryAllByText("Gemini is busy right now.").filter((el) => !el.closest("[role=alert]"))).toHaveLength(0);
  });
});
