import type { ParsedResume } from "./api";

/**
 * The resume editor works on plain strings (one input per field); these helpers
 * convert between that form state and the ParsedResume JSON the API stores.
 */
export interface ExperienceForm {
  role: string;
  company: string;
  period: string;
  highlights: string; // one per line
}

export interface ProjectForm {
  name: string;
  tech: string; // comma separated
  description: string;
}

export interface ResumeForm {
  name: string;
  headline: string;
  email: string;
  phone: string;
  summary: string;
  skills: string; // comma separated
  autoExperience: boolean; // true = let the server work out the years from the dates
  totalExperienceYears: string;
  experience: ExperienceForm[];
  projects: ProjectForm[];
  education: string;
}

const list = (text: string, separator: RegExp) =>
  text
    .split(separator)
    .map((s) => s.trim())
    .filter(Boolean);

export function toForm(p: ParsedResume): ResumeForm {
  return {
    name: p.name ?? "",
    headline: p.headline ?? "",
    email: p.email ?? "",
    phone: p.phone ?? "",
    summary: p.summary ?? "",
    skills: (p.skills ?? []).join(", "),
    autoExperience: p.experience_source !== "manual",
    totalExperienceYears: p.total_experience_years != null ? String(p.total_experience_years) : "",
    experience: (p.experience ?? []).map((x) => ({
      role: x.role ?? "",
      company: x.company ?? "",
      period: x.period ?? "",
      highlights: (x.highlights ?? []).join("\n"),
    })),
    projects: (p.projects ?? []).map((x) => ({
      name: x.name ?? "",
      tech: (x.tech ?? []).join(", "),
      description: x.description ?? "",
    })),
    education: p.education ?? "",
  };
}

export function fromForm(f: ResumeForm): ParsedResume {
  const years = parseFloat(f.totalExperienceYears);

  return {
    name: f.name.trim(),
    headline: f.headline.trim() || null,
    email: f.email.trim() || null,
    phone: f.phone.trim() || null,
    summary: f.summary.trim(),
    skills: [...new Set(list(f.skills, /,/))],
    // null asks the API to calculate the years from the work history dates.
    total_experience_years: f.autoExperience || Number.isNaN(years) ? null : years,
    experience: f.experience
      .filter((x) => x.role.trim() || x.company.trim() || x.period.trim())
      .map((x) => ({
        role: x.role.trim(),
        company: x.company.trim(),
        period: x.period.trim(),
        highlights: list(x.highlights, /\n/),
      })),
    projects: f.projects
      .filter((x) => x.name.trim() || x.description.trim())
      .map((x) => ({
        name: x.name.trim(),
        tech: list(x.tech, /,/),
        description: x.description.trim(),
      })),
    education: f.education.trim() || null,
  };
}
