import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import LoginPage from "./page";
import { ToastProvider } from "@/components/Toast";
import { getToken } from "@/lib/api";
import { call, mockFetch } from "@/test/fetchMock";

const replace = vi.fn();
vi.mock("next/navigation", () => ({ useRouter: () => ({ replace, push: vi.fn() }) }));

afterEach(() => {
  vi.unstubAllGlobals();
  replace.mockReset();
});

function renderPage() {
  render(<ToastProvider><LoginPage /></ToastProvider>);
  return userEvent.setup();
}

describe("login page", () => {
  it("logs in, stores the token and opens the dashboard", async () => {
    const fetch = mockFetch([200, { data: { user: { id: 1, name: "Warzan", email: "w@example.com" }, token: "1|tok" } }]);
    const user = renderPage();

    await user.type(screen.getByLabelText("Email"), "w@example.com");
    await user.type(screen.getByLabelText("Password"), "secret-pass");
    await user.click(screen.getAllByRole("button", { name: "Log in" })[1]);

    expect(call(fetch, 0).url).toContain("/login");
    expect(call(fetch, 0).body).toEqual({ email: "w@example.com", password: "secret-pass" });
    expect(getToken()).toBe("1|tok");
    expect(replace).toHaveBeenCalledWith("/");
  });

  it("registers a new account", async () => {
    const fetch = mockFetch([201, { data: { user: { id: 2, name: "Ali", email: "a@example.com" }, token: "2|tok" } }]);
    const user = renderPage();

    await user.click(screen.getByRole("button", { name: "Create account" }));
    await user.type(screen.getByLabelText("Name"), "Ali");
    await user.type(screen.getByLabelText("Email"), "a@example.com");
    await user.type(screen.getByLabelText("Password"), "secret-pass");
    await user.type(screen.getByLabelText("Confirm password"), "secret-pass");
    await user.click(screen.getAllByRole("button", { name: "Create account" })[1]);

    expect(call(fetch, 0).url).toContain("/register");
    expect(call(fetch, 0).body.password_confirmation).toBe("secret-pass");
    expect(replace).toHaveBeenCalledWith("/");
  });

  it("shows a toast when the password is wrong", async () => {
    mockFetch([422, { message: "Invalid", errors: { email: ["These email and password do not match."] } }]);
    const user = renderPage();

    await user.type(screen.getByLabelText("Email"), "w@example.com");
    await user.type(screen.getByLabelText("Password"), "wrong-pass");
    await user.click(screen.getAllByRole("button", { name: "Log in" })[1]);

    expect((await screen.findByRole("alert")).textContent).toContain("do not match");
    expect(getToken()).toBeNull();
    expect(replace).not.toHaveBeenCalled();
  });
});
