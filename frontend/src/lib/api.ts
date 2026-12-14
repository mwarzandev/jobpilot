export const API_URL = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api";

export type Status = "saved" | "applied" | "interview" | "offer" | "rejected";
export const STATUSES: Status[] = ["saved", "applied", "interview", "offer", "rejected"];

export interface User {
  id: number;
  name: string;
  email: string;
}

export interface MatchReport {
  score: number;
  verdict: string;
  matching_skills: string[];
  missing_skills: string[];
  strengths: string[];
  suggestions: string[];
}

export interface InterviewQuestion {
  question: string;
  category: "technical" | "experience" | "behavioural";
  answer_tips: string;
}

export interface Application {
  id: number;
  job_post_id: number;
  status: Status;
  match_score: number | null;
  match_report: MatchReport | null;
  cover_letter: string | null;
  interview_questions: InterviewQuestion[] | null;
  notes: string | null;
  applied_at: string | null;
}

export interface Job {
  id: number;
  title: string;
  company: string | null;
  location: string | null;
  work_mode: string | null;
  employment_type: string | null;
  salary: string | null;
  experience_required: string | null;
  skills: string[] | null;
  summary: string | null;
  contact_email: string | null;
  source_url: string | null;
  raw_text: string;
  created_at: string;
  similarity?: number;
  application: Application | null;
}

export interface Experience {
  role: string;
  company: string;
  period: string;
  start?: string | null;
  end?: string | null;
  highlights: string[];
}

export interface Project {
  name: string;
  tech: string[];
  description: string;
}

export interface ParsedResume {
  name: string;
  email?: string | null;
  phone?: string | null;
  headline?: string | null;
  summary: string;
  total_experience_years?: number | null;
  /** How total_experience_years was found: from the dates, typed by the user, or the AI's guess. */
  experience_source?: "calculated" | "manual" | "ai";
  skills: string[];
  experience?: Experience[];
  projects?: Project[];
  education?: string | null;
}

export interface Resume {
  id: number;
  file_name: string;
  parsed: ParsedResume | null;
  created_at: string;
}

export interface Stats {
  total: number;
  by_status: Record<Status, number>;
  average_match: number;
}

export interface PageMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface Paginated<T> {
  data: T[];
  meta: PageMeta;
}

export type TaskStatus = "queued" | "running" | "done" | "failed";

export interface AiTask<R = unknown> {
  id: string;
  type: string;
  status: TaskStatus;
  progress: number;
  message: string | null;
  result: R | null;
  error: string | null;
}

// ------------------------------------------------------------------ token

const TOKEN_KEY = "jobpilot.token";
export const UNAUTHORIZED_EVENT = "jobpilot:unauthorized";

export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    // Private mode / storage disabled: the user simply has to log in again next time.
  }
}

// ------------------------------------------------------------------ requests

/** An error from the API, with the HTTP status so callers can react to 401/422/429. */
export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors: Record<string, string[]> = {},
    public retryAfter?: number,
  ) {
    super(message);
    this.name = "ApiError";
  }
}

async function request(path: string, init: RequestInit = {}): Promise<{ status: number; json: Record<string, unknown> }> {
  const isForm = init.body instanceof FormData;
  const token = getToken();

  let res: Response;
  try {
    res = await fetch(`${API_URL}${path}`, {
      ...init,
      headers: {
        Accept: "application/json",
        ...(isForm ? {} : { "Content-Type": "application/json" }),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...init.headers,
      },
    });
  } catch {
    throw new ApiError("Cannot reach the server. Is the Laravel API running?", 0);
  }

  if (res.status === 204) return { status: 204, json: {} };

  const json = (await res.json().catch(() => ({}))) as Record<string, unknown>;

  if (!res.ok) {
    if (res.status === 401) {
      setToken(null);
      if (typeof window !== "undefined") window.dispatchEvent(new Event(UNAUTHORIZED_EVENT));
    }

    const errors = (json.errors ?? {}) as Record<string, string[]>;
    const firstError = Object.values(errors)[0]?.[0];
    const message = firstError ?? (json.message as string | undefined) ?? `Request failed (${res.status})`;

    throw new ApiError(
      res.status === 401 ? "Your session has ended. Please log in again." : message,
      res.status,
      errors,
      typeof json.retry_after === "number" ? json.retry_after : undefined,
    );
  }

  return { status: res.status, json };
}

/** Small fetch wrapper that returns `data` and turns Laravel errors into readable messages. */
export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const { status, json } = await request(path, init);
  return (status === 204 ? undefined : json.data) as T;
}

/** Like api(), for paginated lists: returns `{ data, meta }`. */
export async function apiPage<T>(path: string): Promise<Paginated<T>> {
  const { json } = await request(path);
  return { data: json.data as T[], meta: json.meta as PageMeta };
}

// ------------------------------------------------------------------ background AI tasks

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

export interface RunTaskOptions {
  onProgress?: (task: AiTask) => void;
  /** Time between polls. */
  interval?: number;
  /** Give up waiting after this long (the task keeps running on the server). */
  timeout?: number;
}

/**
 * Starts an AI task (the API answers 202 at once) and polls GET /tasks/{id}
 * until it is done, reporting progress on the way. Resolves with the task result.
 */
export async function runTask<R>(path: string, init: RequestInit, options: RunTaskOptions = {}): Promise<R> {
  const { onProgress, interval = 1500, timeout = 600_000 } = options;
  const started = Date.now();

  let task = await api<AiTask<R>>(path, { method: "POST", ...init });
  onProgress?.(task);

  while (task.status === "queued" || task.status === "running") {
    if (Date.now() - started > timeout) {
      throw new ApiError("This is taking longer than usual. Check that the queue worker is running, then refresh.", 408);
    }
    await sleep(interval);
    task = await api<AiTask<R>>(`/tasks/${task.id}`);
    onProgress?.(task);
  }

  if (task.status === "failed") {
    throw new ApiError(task.error ?? "The AI task failed. Please try again.", 500);
  }

  return task.result as R;
}
