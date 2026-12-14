"use client";

import { useEffect, useState } from "react";
import { api, runTask, type AiTask, type Resume } from "@/lib/api";
import { Button, Card, Chip, ErrorBox, TaskProgress } from "@/components/ui";
import ResumeEditor from "@/components/ResumeEditor";
import { useToast } from "@/components/Toast";

export default function ResumePage() {
  const toast = useToast();
  const [resume, setResume] = useState<Resume | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [task, setTask] = useState<AiTask | null>(null);
  const [editing, setEditing] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  // Stays under the button after a failed upload (a toast alone is easy to miss after a long wait).
  const [uploadError, setUploadError] = useState<string | null>(null);

  useEffect(() => {
    api<Resume | null>("/resume").then(setResume).catch((e) => setLoadError(e.message));
  }, []);

  async function upload(e: React.FormEvent) {
    e.preventDefault();
    if (!file) return;
    const body = new FormData();
    body.append("file", file);
    setTask({ id: "", type: "parse_resume", status: "queued", progress: 0, message: "Uploading", result: null, error: null });
    setUploadError(null);
    try {
      const result = await runTask<{ resume: Resume }>("/resume", { body }, { onProgress: setTask });
      setResume(result.resume);
      setFile(null);
      setEditing(false);
      toast.success("Resume read. Check the details below and fix anything the AI got wrong.");
    } catch (e) {
      setUploadError((e as Error).message);
      toast.error((e as Error).message);
    } finally {
      setTask(null);
    }
  }

  const p = resume?.parsed;
  const loading = task !== null;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold">My resume</h1>
        <p className="text-slate-600">Upload your PDF once. Gemini reads it and uses it for every match and cover letter.</p>
      </div>

      <ErrorBox message={loadError} />

      <Card>
        <form onSubmit={upload} className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <input
            type="file"
            accept="application/pdf"
            onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            className="flex-1 text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium"
          />
          <Button loading={loading} disabled={!file}>
            {loading ? "Reading your resume..." : resume ? "Replace resume" : "Upload & parse"}
          </Button>
        </form>
        {task && (
          <div className="mt-3">
            <TaskProgress progress={task.progress} message={task.message} />
          </div>
        )}
        {uploadError && !task && (
          <div className="mt-3">
            <ErrorBox message={uploadError} />
          </div>
        )}
      </Card>

      {resume && p && editing && (
        <ResumeEditor
          resume={resume}
          onCancel={() => setEditing(false)}
          onSaved={(updated) => { setResume(updated); setEditing(false); }}
        />
      )}

      {p && !editing && (
        <Card className="space-y-5">
          <div className="flex items-start justify-between gap-4">
            <div>
              <p className="text-xs text-slate-500">From {resume?.file_name}</p>
              <h2 className="text-xl font-bold">{p.name}</h2>
              {p.headline && <p className="text-slate-600">{p.headline}</p>}
              <p className="mt-1 text-sm text-slate-500">
                {[p.email, p.phone, p.total_experience_years != null && `${p.total_experience_years} yrs experience`]
                  .filter(Boolean)
                  .join(" · ")}
                {p.experience_source === "calculated" && (
                  <span className="ml-1 text-xs text-emerald-700" title="Worked out from the dates in your work history">
                    (from your dates)
                  </span>
                )}
              </p>
            </div>
            <Button variant="secondary" onClick={() => setEditing(true)}>
              ✏️ Edit details
            </Button>
          </div>

          <p className="text-sm leading-relaxed">{p.summary}</p>

          <Section title="Skills">
            <div className="flex flex-wrap gap-1.5">
              {p.skills.map((s) => <Chip key={s}>{s}</Chip>)}
            </div>
          </Section>

          {!!p.experience?.length && (
            <Section title="Experience">
              <div className="space-y-3">
                {p.experience.map((x, i) => (
                  <div key={i}>
                    <p className="font-medium">{x.role} · {x.company}</p>
                    <p className="text-xs text-slate-500">{x.period}</p>
                    <ul className="mt-1 list-disc pl-5 text-sm text-slate-700">
                      {x.highlights?.map((h, j) => <li key={j}>{h}</li>)}
                    </ul>
                  </div>
                ))}
              </div>
            </Section>
          )}

          {!!p.projects?.length && (
            <Section title="Projects">
              <div className="grid gap-3 md:grid-cols-2">
                {p.projects.map((x, i) => (
                  <div key={i} className="rounded-lg border border-slate-200 p-3">
                    <p className="font-medium">{x.name}</p>
                    <p className="text-sm text-slate-600">{x.description}</p>
                    <p className="mt-1 text-xs text-slate-500">{x.tech?.join(", ")}</p>
                  </div>
                ))}
              </div>
            </Section>
          )}

          {p.education && <Section title="Education"><p className="text-sm">{p.education}</p></Section>}
        </Card>
      )}
    </div>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div>
      <h3 className="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">{title}</h3>
      {children}
    </div>
  );
}
