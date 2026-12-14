import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import ResumeEditor from "./ResumeEditor";
import { ToastProvider } from "./Toast";
import type { Resume } from "@/lib/api";
import { call, mockFetch } from "@/test/fetchMock";

afterEach(() => vi.unstubAllGlobals());

const resume: Resume = {
  id: 5,
  file_name: "cv.pdf",
  created_at: "2026-12-14",
  parsed: {
    name: "Warzan",
    summary: "Engineer",
    total_experience_years: 1.5,
    experience_source: "ai",
    skills: ["PHP"],
    experience: [{ role: "Dev", company: "InfraTMS", period: "Jan 2023 - Present", highlights: [] }],
  },
};

function renderEditor(onSaved = vi.fn()) {
  render(
    <ToastProvider>
      <ResumeEditor resume={resume} onSaved={onSaved} onCancel={vi.fn()} />
    </ToastProvider>,
  );
  return onSaved;
}

describe("<ResumeEditor>", () => {
  it("sends the corrected resume to the API", async () => {
    const fetch = mockFetch([200, { data: { ...resume, parsed: { ...resume.parsed, name: "Muhammad Warzan" } } }]);
    const onSaved = renderEditor();
    const user = userEvent.setup();

    const name = screen.getByLabelText("Name");
    await user.clear(name);
    await user.type(name, "Muhammad Warzan");

    const skills = screen.getByLabelText("Skills (comma separated)");
    await user.clear(skills);
    await user.type(skills, "PHP, Laravel");

    // Type the years by hand instead of calculating them.
    await user.click(screen.getByLabelText(/Calculate from my work history/));
    const years = screen.getByLabelText("Years of experience") as HTMLInputElement;
    await user.clear(years);
    await user.type(years, "2.5");
    expect(years.value).toBe("2.5");

    await user.click(screen.getByText("Save changes"));

    const { url, init, body } = call(fetch, 0);
    expect(url).toContain("/resume/5");
    expect(init.method).toBe("PUT");
    expect(body.parsed.name).toBe("Muhammad Warzan");
    expect(body.parsed.skills).toEqual(["PHP", "Laravel"]);
    expect(body.parsed.total_experience_years).toBe(2.5);
    expect(body.parsed.experience[0].company).toBe("InfraTMS");
    expect(onSaved).toHaveBeenCalledOnce();
    expect(await screen.findByRole("status")).toBeTruthy();
  });

  it("can add and remove experience rows", async () => {
    renderEditor();
    const user = userEvent.setup();

    await user.click(screen.getAllByText("+ Add")[0]);
    expect(screen.getByLabelText("Role 2")).toBeTruthy();

    await user.click(screen.getAllByText("Remove")[0]);
    expect(screen.queryByLabelText("Role 2")).toBeNull();
  });

  it("shows server validation errors next to the field", async () => {
    mockFetch([422, { message: "Invalid", errors: { "parsed.name": ["The name field is required."] } }]);
    renderEditor();
    const user = userEvent.setup();

    await user.click(screen.getByText("Save changes"));

    expect(await screen.findByRole("alert")).toBeTruthy();
    expect(screen.getAllByText("The name field is required.").length).toBeGreaterThan(0);
  });
});
