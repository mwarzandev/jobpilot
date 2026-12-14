import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { ToastProvider, useToast } from "./Toast";

function Trigger() {
  const toast = useToast();
  return (
    <>
      <button onClick={() => toast.error("Gemini is busy")}>fail</button>
      <button onClick={() => toast.success("Saved")}>ok</button>
    </>
  );
}

describe("toasts", () => {
  it("shows errors as alerts and can be dismissed", async () => {
    render(<ToastProvider><Trigger /></ToastProvider>);

    await userEvent.click(screen.getByText("fail"));
    expect(screen.getByRole("alert").textContent).toContain("Gemini is busy");

    await userEvent.click(screen.getByLabelText("Dismiss"));
    expect(screen.queryByRole("alert")).toBeNull();
  });

  it("hides itself after a few seconds and does not repeat the same message", () => {
    vi.useFakeTimers();
    render(<ToastProvider><Trigger /></ToastProvider>);

    act(() => {
      screen.getByText("ok").click();
      screen.getByText("ok").click();
    });
    expect(screen.getAllByRole("status")).toHaveLength(1);

    act(() => vi.advanceTimersByTime(4000));
    expect(screen.queryByRole("status")).toBeNull();
    vi.useRealTimers();
  });
});
