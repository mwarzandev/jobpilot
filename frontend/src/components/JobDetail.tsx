"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { api, runTask, STATUSES, type AiTask, type Application, type Job, type Status } from "@/lib/api";
import { Button, Card, Chip, ErrorBox, ScoreRing, TaskProgress } from "@/components/ui";
import { useToast } from "@/components/Toast";

type Action = "analyze" | "cover-letter" | "interview-questions";

const DONE_MESSAGE: Record<Action, string> = {
  analyze: "Match analysis ready.",
  "cover-letter": "Cover letter written.",
  "interview-questions": "Interview questions ready.",
};

export default function JobDetail({ id }: { id: string }) {
  const router = useRouter();
  const toast = useToast();
  const [job, setJob] = useState<Job | null>(null);
  const [app, setApp] = useState<Application | null>(null);
  // Each AI action has its own progress, so several can run at the same time.
  const [running, setRunning] = useState<Partial<Record<Action, AiTask | "starting">>>({});
  const [saving, setSaving] = useState(false);
  // Last error per AI action, shown under its button until the next try.
  const [errors, setErrors] = useState<Partial<Record<Action, string>>>({});
  const [loadError, setLoadError] = useState<string | null>(null);
  const [tone, setTone] = useState("professional");
  const [length, setLength] = useState("medium");
  const [letter, setLetter] = useState("");
  const [notes, setNotes] = useState("");
  const [copied, setCopied] = useState(false);
  const [showPost, setShowPost] = useState(false);

  useEffect(() => {
    api<Job>(`/jobs/${id}`)
      .then((j) => {
        setJob(j);
        setApp(j.application);
        setLetter(j.application?.cover_letter ?? "");
        setNotes(j.application?.notes ?? "");
      })
      .catch((e) => setLoadError(e.message));
  }, [id]);

  /** Fields each action writes, so a finished task never overwrites another one's result. */
  const FIELDS: Record<Action, (keyof Application)[]> = {
    analyze: ["match_score", "match_report"],
    "cover-letter": ["cover_letter"],
    "interview-questions": ["interview_questions"],
  };

  /** Queues the AI work on the server and polls it, showing progress under the button. */
  async function runAi(action: Action) {
    if (running[action]) return;
    setRunning((r) => ({ ...r, [action]: "starting" }));
    setErrors((er) => ({ ...er, [action]: undefined }));
    try {
      const body = action === "cover-letter" ? JSON.stringify({ tone, length }) : undefined;
      const { application } = await runTask<{ application: Application }>(
        `/jobs/${id}/${action}`,
        { body },
        { onProgress: (t) => setRunning((r) => ({ ...r, [action]: t })) },
      );
      const fresh = Object.fromEntries(FIELDS[action].map((f) => [f, application[f]]));
      setApp((prev) => (prev ? { ...prev, ...fresh } : application));
      if (action === "cover-letter") setLetter(application.cover_letter ?? "");
      toast.success(DONE_MESSAGE[action]);
    } catch (e) {
      setErrors((er) => ({ ...er, [action]: (e as Error).message }));
      toast.error((e as Error).message);
    } finally {
      setRunning((r) => {
        const next = { ...r };
        delete next[action];
        return next;
      });
    }
  }

  const progressFor = (action: Action) => {
    const t = running[action];
    if (t && t !== "starting") {
      return (
        <div className="mt-4">
          <TaskProgress progress={t.progress} message={t.message} />
        </div>
      );
    }
    return !t && errors[action] ? (
      <div className="mt-4">
        <ErrorBox message={errors[action] ?? null} />
      </div>
    ) : null;
  };

  async function save(changes: Partial<Pick<Application, "status" | "cover_letter" | "notes">>) {
    if (!app) return;
    setSaving(true);
    try {
      setApp(await api<Application>(`/applications/${app.id}`, { method: "PATCH", body: JSON.stringify(changes) }));
      toast.success(changes.status ? `Status changed to ${changes.status}.` : "Saved.");
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setSaving(false);
    }
  }

  async function remove() {
    if (!window.confirm("Delete this job?")) return;
    try {
      await api(`/jobs/${id}`, { method: "DELETE" });
      toast.success("Job deleted.");
      router.push("/");
    } catch (e) {
      toast.error((e as Error).message);
    }
  }

  if (!job) return loadError ? <ErrorBox message={loadError} /> : <p className="text-slate-500">Loading...</p>;

  const report = app?.match_report;

  return (
    <div className="space-y-6">
      <Link href="/" className="text-sm text-slate-500 hover:text-slate-800">← All jobs</Link>

      {/* Header */}
      <Card>
        <div className="flex flex-col justify-between gap-4 md:flex-row md:items-start">
          <div>
            <h1 className="text-2xl font-bold">{job.title}</h1>
            <p className="text-slate-600">{[job.company, job.location, job.work_mode, job.employment_type].filter(Boolean).join(" · ")}</p>
            <div className="mt-2 flex flex-wrap gap-x-4 text-sm text-slate-500">
              {job.salary && <span>💰 {job.salary}</span>}
              {job.experience_required && <span>🧭 {job.experience_required}</span>}
              {job.contact_email && <span>✉️ {job.contact_email}</span>}
              {job.source_url && <a href={job.source_url} target="_blank" className="text-emerald-700 underline">Original post</a>}
            </div>
          </div>
          <div className="flex items-center gap-2">
            <select
              value={app?.status ?? "saved"}
              onChange={(e) => save({ status: e.target.value as Status })}
              className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm capitalize"
            >
              {STATUSES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
            <Button variant="danger" onClick={remove}>Delete</Button>
          </div>
        </div>
        {job.summary && <p className="mt-4 text-sm leading-relaxed">{job.summary}</p>}
        <div className="mt-3 flex flex-wrap gap-1.5">
          {(job.skills ?? []).map((s) => <Chip key={s}>{s}</Chip>)}
        </div>
        <button onClick={() => setShowPost(!showPost)} className="mt-3 text-sm text-slate-500 underline">
          {showPost ? "Hide" : "Show"} full job post
        </button>
        {showPost && <pre className="mt-2 max-h-80 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-xs">{job.raw_text}</pre>}
      </Card>

      {/* Match analysis */}
      <Card>
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">Resume match</h2>
          <Button onClick={() => runAi("analyze")} loading={!!running["analyze"]} variant={report ? "secondary" : "primary"}>
            {report ? "Re-analyze" : "Analyze my fit"}
          </Button>
        </div>
        {progressFor("analyze")}
        {report ? (
          <div className="mt-4 space-y-4">
            <div className="flex items-center gap-4">
              <ScoreRing score={app!.match_score ?? report.score} />
              <p className="text-slate-700">{report.verdict}</p>
            </div>
            <div className="grid gap-4 md:grid-cols-2">
              <List title="✅ Matching skills" items={report.matching_skills} chips tone="green" />
              <List title="⚠️ Missing skills" items={report.missing_skills} chips tone="red" />
              <List title="💪 Strengths" items={report.strengths} />
              <List title="💡 Before you apply" items={report.suggestions} />
            </div>
          </div>
        ) : (
          <p className="mt-2 text-sm text-slate-500">See how well your resume fits this job and what is missing.</p>
        )}
      </Card>

      {/* Cover letter */}
      <Card>
        <div className="flex flex-col justify-between gap-3 md:flex-row md:items-center">
          <h2 className="text-lg font-semibold">Cover letter</h2>
          <div className="flex flex-wrap items-center gap-2">
            <select value={tone} onChange={(e) => setTone(e.target.value)} className="rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm">
              <option value="professional">Professional</option>
              <option value="friendly">Friendly</option>
              <option value="confident">Confident</option>
            </select>
            <select value={length} onChange={(e) => setLength(e.target.value)} className="rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm">
              <option value="short">Short</option>
              <option value="medium">Medium</option>
            </select>
            <Button onClick={() => runAi("cover-letter")} loading={!!running["cover-letter"]} variant={letter ? "secondary" : "primary"}>
              {letter ? "Regenerate" : "Write with AI"}
            </Button>
          </div>
        </div>
        {progressFor("cover-letter")}
        {letter ? (
          <div className="mt-4 space-y-3">
            <textarea
              value={letter}
              onChange={(e) => setLetter(e.target.value)}
              rows={14}
              className="w-full rounded-lg border border-slate-300 p-3 text-sm leading-relaxed outline-none focus:border-emerald-500"
            />
            <div className="flex gap-2">
              <Button
                variant="secondary"
                onClick={() => { navigator.clipboard.writeText(letter); setCopied(true); setTimeout(() => setCopied(false), 1500); }}
              >
                {copied ? "Copied!" : "Copy"}
              </Button>
              <Button variant="secondary" loading={saving} onClick={() => save({ cover_letter: letter })}>
                Save edits
              </Button>
            </div>
          </div>
        ) : (
          <p className="mt-2 text-sm text-slate-500">A letter written for this job, using only what is in your resume.</p>
        )}
      </Card>

      {/* Interview prep */}
      <Card>
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">Interview prep</h2>
          <Button onClick={() => runAi("interview-questions")} loading={!!running["interview-questions"]} variant={app?.interview_questions ? "secondary" : "primary"}>
            {app?.interview_questions ? "New questions" : "Generate questions"}
          </Button>
        </div>
        {progressFor("interview-questions")}
        {app?.interview_questions ? (
          <ol className="mt-4 space-y-3">
            {app.interview_questions.map((q, i) => (
              <li key={i} className="rounded-lg border border-slate-200 p-3">
                <div className="flex items-start justify-between gap-3">
                  <p className="font-medium">{i + 1}. {q.question}</p>
                  <Chip>{q.category}</Chip>
                </div>
                <p className="mt-1 text-sm text-slate-600">💡 {q.answer_tips}</p>
              </li>
            ))}
          </ol>
        ) : (
          <p className="mt-2 text-sm text-slate-500">Likely questions for this role, with tips based on your own experience.</p>
        )}
      </Card>

      {/* Notes */}
      <Card>
        <h2 className="mb-2 text-lg font-semibold">Notes</h2>
        <textarea
          value={notes}
          onChange={(e) => setNotes(e.target.value)}
          rows={3}
          placeholder="Who you contacted, interview date, salary discussed..."
          className="w-full rounded-lg border border-slate-300 p-3 text-sm outline-none focus:border-emerald-500"
        />
        <Button className="mt-2" variant="secondary" loading={saving} onClick={() => save({ notes })}>Save notes</Button>
      </Card>
    </div>
  );
}

function List({ title, items, chips, tone }: { title: string; items: string[]; chips?: boolean; tone?: "green" | "red" }) {
  return (
    <div>
      <h3 className="mb-2 text-sm font-semibold">{title}</h3>
      {items.length === 0 ? (
        <p className="text-sm text-slate-400">None</p>
      ) : chips ? (
        <div className="flex flex-wrap gap-1.5">{items.map((s) => <Chip key={s} tone={tone}>{s}</Chip>)}</div>
      ) : (
        <ul className="list-disc space-y-1 pl-5 text-sm text-slate-700">{items.map((s, i) => <li key={i}>{s}</li>)}</ul>
      )}
    </div>
  );
}
