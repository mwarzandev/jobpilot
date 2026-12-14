"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { api, apiPage, runTask, STATUSES, type AiTask, type Job, type PageMeta, type Stats, type Status } from "@/lib/api";
import { Button, Card, Chip, ErrorBox, StatusBadge, TaskProgress } from "@/components/ui";
import { useToast } from "@/components/Toast";

const PER_PAGE = 12;

export default function Dashboard() {
  const toast = useToast();
  const [jobs, setJobs] = useState<Job[]>([]);
  const [meta, setMeta] = useState<PageMeta | null>(null);
  const [page, setPage] = useState(1);
  const [stats, setStats] = useState<Stats | null>(null);
  const [filter, setFilter] = useState<Status | "">("");
  const [loadError, setLoadError] = useState<string | null>(null);

  // Smart search
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<Job[] | null>(null);
  const [searching, setSearching] = useState(false);

  // Bumping this number reloads the list (e.g. after adding a job).
  const [reloadKey, setReloadKey] = useState(0);
  const reload = useCallback(() => setReloadKey((k) => k + 1), []);

  useEffect(() => {
    let active = true;
    const params = new URLSearchParams({ page: String(page), per_page: String(PER_PAGE) });
    if (filter) params.set("status", filter);

    Promise.all([apiPage<Job>(`/jobs?${params}`), api<Stats>("/stats")])
      .then(([list, s]) => {
        if (!active) return;
        setJobs(list.data);
        setMeta(list.meta);
        setStats(s);
        setLoadError(null);
      })
      .catch((e: Error) => active && setLoadError(e.message));
    return () => {
      active = false;
    };
  }, [filter, page, reloadKey]);

  async function search(e: React.FormEvent) {
    e.preventDefault();
    if (!query.trim()) return setResults(null);
    setSearching(true);
    try {
      setResults(await api<Job[]>(`/jobs/search?q=${encodeURIComponent(query)}`));
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSearching(false);
    }
  }

  function changeFilter(value: Status | "") {
    setFilter(value);
    setPage(1);
  }

  const shown = results ?? jobs;

  return (
    <div className="space-y-8">
      <div>
        <h1 className="text-2xl font-bold">Your job hunt</h1>
        <p className="text-slate-600">Paste a job post and let Gemini do the boring parts.</p>
      </div>

      {stats && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
          <StatCard label="Total jobs" value={stats.total} />
          {STATUSES.map((s) => (
            <StatCard key={s} label={s} value={stats.by_status[s]} />
          ))}
          <StatCard label="Avg match" value={`${stats.average_match}%`} />
        </div>
      )}

      <ErrorBox message={loadError} />

      <AddJob onAdded={() => { setPage(1); reload(); }} />

      <Card>
        <form onSubmit={search} className="flex flex-col gap-3 sm:flex-row">
          <input
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder='Smart search, e.g. "remote PHP backend jobs" or "roles that use AI"'
            className="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500"
          />
          <Button loading={searching}>Search by meaning</Button>
          {results && (
            <Button type="button" variant="secondary" onClick={() => { setResults(null); setQuery(""); }}>
              Clear
            </Button>
          )}
        </form>
        <p className="mt-2 text-xs text-slate-500">
          Uses Gemini embeddings, so it finds jobs with the same meaning even when the words are different.
        </p>
      </Card>

      <div>
        <div className="mb-3 flex items-center justify-between">
          <h2 className="font-semibold">
            {results ? `Search results (${results.length})` : `Saved jobs${meta ? ` (${meta.total})` : ""}`}
          </h2>
          {!results && (
            <select
              value={filter}
              onChange={(e) => changeFilter(e.target.value as Status | "")}
              className="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm capitalize"
            >
              <option value="">All statuses</option>
              {STATUSES.map((s) => (
                <option key={s} value={s}>{s}</option>
              ))}
            </select>
          )}
        </div>

        {shown.length === 0 ? (
          <Card className="text-center text-sm text-slate-500">
            {results ? "No matching jobs." : filter ? `No jobs with status "${filter}".` : "No jobs yet. Paste your first job post above."}
          </Card>
        ) : (
          <div className="grid gap-3 md:grid-cols-2">
            {shown.map((job) => (
              <JobCard key={job.id} job={job} />
            ))}
          </div>
        )}

        {!results && meta && meta.last_page > 1 && (
          <Pagination meta={meta} onPage={setPage} />
        )}
      </div>
    </div>
  );
}

function Pagination({ meta, onPage }: { meta: PageMeta; onPage: (page: number) => void }) {
  return (
    <nav className="mt-4 flex items-center justify-center gap-3 text-sm" aria-label="Pagination">
      <Button variant="secondary" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
        ← Previous
      </Button>
      <span className="text-slate-600">
        Page {meta.current_page} of {meta.last_page}
      </span>
      <Button variant="secondary" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
        Next →
      </Button>
    </nav>
  );
}

function StatCard({ label, value }: { label: string; value: number | string }) {
  return (
    <Card className="!p-4">
      <p className="text-xs font-medium capitalize text-slate-500">{label}</p>
      <p className="text-2xl font-bold">{value}</p>
    </Card>
  );
}

function JobCard({ job }: { job: Job }) {
  return (
    <Link href={`/jobs/${job.id}`}>
      <Card className="h-full transition hover:border-emerald-400 hover:shadow">
        <div className="flex items-start justify-between gap-3">
          <div>
            <h3 className="font-semibold">{job.title}</h3>
            <p className="text-sm text-slate-600">
              {[job.company, job.location, job.work_mode].filter(Boolean).join(" · ")}
            </p>
          </div>
          <div className="flex flex-col items-end gap-1">
            {job.application && <StatusBadge status={job.application.status} />}
            {job.application?.match_score != null && (
              <span className="text-xs font-semibold text-emerald-700">{job.application.match_score}% match</span>
            )}
            {job.similarity != null && (
              <span className="text-xs text-slate-500">relevance {Math.round(job.similarity * 100)}%</span>
            )}
          </div>
        </div>
        <div className="mt-3 flex flex-wrap gap-1.5">
          {(job.skills ?? []).slice(0, 6).map((s) => (
            <Chip key={s}>{s}</Chip>
          ))}
        </div>
      </Card>
    </Link>
  );
}

function AddJob({ onAdded }: { onAdded: () => void }) {
  const toast = useToast();
  const [mode, setMode] = useState<"text" | "url">("text");
  const [value, setValue] = useState("");
  const [task, setTask] = useState<AiTask | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setTask({ id: "", type: "parse_job", status: "queued", progress: 0, message: "Sending", result: null, error: null });
    setError(null);
    try {
      const { job } = await runTask<{ job: Job }>(
        "/jobs",
        { body: JSON.stringify({ [mode]: value }) },
        { onProgress: setTask },
      );
      setValue("");
      toast.success(`Added "${job.title}"${job.company ? ` at ${job.company}` : ""}.`);
      onAdded();
    } catch (e) {
      setError((e as Error).message);
      toast.error((e as Error).message);
    } finally {
      setTask(null);
    }
  }

  const loading = task !== null;

  return (
    <Card>
      <div className="mb-3 flex items-center justify-between">
        <h2 className="font-semibold">Add a job</h2>
        <div className="flex rounded-lg border border-slate-200 p-0.5 text-sm">
          {(["text", "url"] as const).map((m) => (
            <button
              key={m}
              type="button"
              onClick={() => setMode(m)}
              className={`rounded-md px-3 py-1 ${mode === m ? "bg-slate-900 text-white" : "text-slate-600"}`}
            >
              {m === "text" ? "Paste text" : "From link"}
            </button>
          ))}
        </div>
      </div>
      <form onSubmit={submit} className="space-y-3">
        {mode === "text" ? (
          <textarea
            value={value}
            onChange={(e) => setValue(e.target.value)}
            rows={5}
            placeholder="Paste the full job description here..."
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500"
          />
        ) : (
          <input
            value={value}
            onChange={(e) => setValue(e.target.value)}
            type="url"
            placeholder="https://company.com/careers/software-engineer"
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500"
          />
        )}
        {task && <TaskProgress progress={task.progress} message={task.message} />}
        {error && !task && <ErrorBox message={error} />}
        <Button loading={loading} disabled={!value.trim()}>
          {loading ? "Gemini is reading the job..." : "Extract with AI"}
        </Button>
      </form>
    </Card>
  );
}
