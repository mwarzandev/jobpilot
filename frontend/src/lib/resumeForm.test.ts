import { describe, expect, it } from "vitest";
import { fromForm, toForm } from "./resumeForm";
import type { ParsedResume } from "./api";

const parsed: ParsedResume = {
  name: "Muhammad Warzan",
  headline: "Full stack engineer",
  email: "w@example.com",
  phone: null,
  summary: "Builds things",
  total_experience_years: 2.5,
  experience_source: "calculated",
  skills: ["Laravel", "Next.js"],
  experience: [{ role: "Dev", company: "InfraTMS", period: "Jan 2023 - Present", highlights: ["APIs", "Queues"] }],
  projects: [{ name: "JobPilot", tech: ["Laravel", "Gemini"], description: "AI assistant" }],
  education: "BSCS",
};

describe("resume form helpers", () => {
  it("round-trips a parsed resume", () => {
    const back = fromForm(toForm(parsed));

    expect(back.name).toBe("Muhammad Warzan");
    expect(back.skills).toEqual(["Laravel", "Next.js"]);
    expect(back.experience?.[0].highlights).toEqual(["APIs", "Queues"]);
    expect(back.projects?.[0].tech).toEqual(["Laravel", "Gemini"]);
    expect(back.phone).toBeNull();
  });

  it("asks the server to calculate experience unless the user typed a number", () => {
    const form = toForm(parsed);
    expect(form.autoExperience).toBe(true);
    expect(fromForm(form).total_experience_years).toBeNull();

    expect(fromForm({ ...form, autoExperience: false, totalExperienceYears: "3.5" }).total_experience_years).toBe(3.5);
    expect(toForm({ ...parsed, experience_source: "manual" }).autoExperience).toBe(false);
  });

  it("cleans up skills, empty rows and blank lines", () => {
    const form = toForm(parsed);
    const out = fromForm({
      ...form,
      skills: " PHP, Laravel ,, PHP ",
      experience: [...form.experience, { role: "", company: "", period: "", highlights: "" }],
      projects: [{ name: "X", tech: "", description: "" }],
    });

    expect(out.skills).toEqual(["PHP", "Laravel"]);
    expect(out.experience).toHaveLength(1);
    expect(out.projects?.[0].tech).toEqual([]);
  });
});
