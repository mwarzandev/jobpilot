"use client";

import { useState } from "react";
import { api, ApiError, type Resume } from "@/lib/api";
import { fromForm, toForm, type ExperienceForm, type ProjectForm, type ResumeForm } from "@/lib/resumeForm";
import { Button, Card } from "@/components/ui";
import { useToast } from "@/components/Toast";

const input = "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500";

/** Fix anything the AI read wrong (name, skills, experience years, dates...). */
export default function ResumeEditor({
  resume,
  onSaved,
  onCancel,
}: {
  resume: Resume;
  onSaved: (resume: Resume) => void;
  onCancel: () => void;
}) {
  const toast = useToast();
  const [form, setForm] = useState<ResumeForm>(() => toForm(resume.parsed!));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);

  const set = <K extends keyof ResumeForm>(key: K, value: ResumeForm[K]) => setForm((f) => ({ ...f, [key]: value }));

  const setExperience = (i: number, patch: Partial<ExperienceForm>) =>
    set("experience", form.experience.map((x, j) => (j === i ? { ...x, ...patch } : x)));
  const setProject = (i: number, patch: Partial<ProjectForm>) =>
    set("projects", form.projects.map((x, j) => (j === i ? { ...x, ...patch } : x)));

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const updated = await api<Resume>(`/resume/${resume.id}`, {
        method: "PUT",
        body: JSON.stringify({ parsed: fromForm(form) }),
      });
      toast.success("Resume saved. New matches and cover letters will use these details.");
      onSaved(updated);
    } catch (err) {
      if (err instanceof ApiError) setErrors(err.errors);
      toast.error((err as Error).message);
    } finally {
      setSaving(false);
    }
  }

  const error = (key: string) => errors[`parsed.${key}`]?.[0];

  return (
    <Card>
      <form onSubmit={save} className="space-y-5" aria-label="Edit resume">
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold">Edit resume details</h2>
          <p className="text-xs text-slate-500">From {resume.file_name}</p>
        </div>

        <div className="grid gap-3 md:grid-cols-2">
          <Field label="Name" error={error("name")}>
            <input className={input} value={form.name} onChange={(e) => set("name", e.target.value)} required />
          </Field>
          <Field label="Headline">
            <input className={input} value={form.headline} onChange={(e) => set("headline", e.target.value)} />
          </Field>
          <Field label="Email">
            <input className={input} value={form.email} onChange={(e) => set("email", e.target.value)} />
          </Field>
          <Field label="Phone">
            <input className={input} value={form.phone} onChange={(e) => set("phone", e.target.value)} />
          </Field>
        </div>

        <Field label="Summary">
          <textarea className={input} rows={3} value={form.summary} onChange={(e) => set("summary", e.target.value)} />
        </Field>

        <Field label="Skills (comma separated)" error={error("skills")}>
          <input className={input} value={form.skills} onChange={(e) => set("skills", e.target.value)} />
        </Field>

        <fieldset className="rounded-lg border border-slate-200 p-3">
          <legend className="px-1 text-sm font-medium text-slate-700">Total experience</legend>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={form.autoExperience}
              onChange={(e) => set("autoExperience", e.target.checked)}
            />
            Calculate from my work history dates (recommended)
          </label>
          {!form.autoExperience && (
            <div className="mt-2 flex items-center gap-2">
              <input
                aria-label="Years of experience"
                type="number"
                min={0}
                max={60}
                step={0.1}
                className={`${input} w-28`}
                value={form.totalExperienceYears}
                onChange={(e) => set("totalExperienceYears", e.target.value)}
              />
              <span className="text-sm text-slate-500">years</span>
            </div>
          )}
          {error("total_experience_years") && <p className="mt-1 text-xs text-red-600">{error("total_experience_years")}</p>}
        </fieldset>

        <Section
          title="Experience"
          onAdd={() => set("experience", [...form.experience, { role: "", company: "", period: "", highlights: "" }])}
        >
          {form.experience.map((x, i) => (
            <div key={i} className="space-y-2 rounded-lg border border-slate-200 p-3">
              <div className="grid gap-2 md:grid-cols-3">
                <input aria-label={`Role ${i + 1}`} placeholder="Role" className={input} value={x.role} onChange={(e) => setExperience(i, { role: e.target.value })} />
                <input aria-label={`Company ${i + 1}`} placeholder="Company" className={input} value={x.company} onChange={(e) => setExperience(i, { company: e.target.value })} />
                <input aria-label={`Period ${i + 1}`} placeholder="Jan 2023 - Present" className={input} value={x.period} onChange={(e) => setExperience(i, { period: e.target.value })} />
              </div>
              <textarea
                aria-label={`Highlights ${i + 1}`}
                placeholder="Highlights, one per line"
                rows={3}
                className={input}
                value={x.highlights}
                onChange={(e) => setExperience(i, { highlights: e.target.value })}
              />
              <RemoveButton onClick={() => set("experience", form.experience.filter((_, j) => j !== i))} />
            </div>
          ))}
        </Section>

        <Section
          title="Projects"
          onAdd={() => set("projects", [...form.projects, { name: "", tech: "", description: "" }])}
        >
          {form.projects.map((x, i) => (
            <div key={i} className="space-y-2 rounded-lg border border-slate-200 p-3">
              <div className="grid gap-2 md:grid-cols-2">
                <input aria-label={`Project name ${i + 1}`} placeholder="Name" className={input} value={x.name} onChange={(e) => setProject(i, { name: e.target.value })} />
                <input aria-label={`Project tech ${i + 1}`} placeholder="Tech, comma separated" className={input} value={x.tech} onChange={(e) => setProject(i, { tech: e.target.value })} />
              </div>
              <textarea
                aria-label={`Project description ${i + 1}`}
                placeholder="What it does"
                rows={2}
                className={input}
                value={x.description}
                onChange={(e) => setProject(i, { description: e.target.value })}
              />
              <RemoveButton onClick={() => set("projects", form.projects.filter((_, j) => j !== i))} />
            </div>
          ))}
        </Section>

        <Field label="Education">
          <textarea className={input} rows={2} value={form.education} onChange={(e) => set("education", e.target.value)} />
        </Field>

        <div className="flex gap-2">
          <Button loading={saving}>Save changes</Button>
          <Button type="button" variant="secondary" onClick={onCancel} disabled={saving}>
            Cancel
          </Button>
        </div>
      </form>
    </Card>
  );
}

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
  return (
    <label className="block space-y-1">
      <span className="text-sm font-medium text-slate-700">{label}</span>
      {children}
      {error && <span className="block text-xs text-red-600">{error}</span>}
    </label>
  );
}

function Section({ title, onAdd, children }: { title: string; onAdd: () => void; children: React.ReactNode }) {
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-semibold uppercase tracking-wide text-slate-500">{title}</h3>
        <button type="button" onClick={onAdd} className="text-sm font-medium text-emerald-700 hover:underline">
          + Add
        </button>
      </div>
      {children}
    </div>
  );
}

function RemoveButton({ onClick }: { onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="text-xs text-red-600 hover:underline">
      Remove
    </button>
  );
}
