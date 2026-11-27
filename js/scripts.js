(() => {
const storageKey = "user-color-scheme";
const root = document.documentElement;
const mediaQuery = window.matchMedia("(prefers-color-scheme: dark)");
const toggle = document.querySelector("[data-mode-toggle]");
const toggleText = document.querySelector("[data-mode-toggle-text]");
const status = document.querySelector("[data-mode-status]");

if (!toggle || !toggleText || !status) {
return;
}

function getSystemMode() {
return mediaQuery.matches ? "dark" : "light";
}

function getStoredMode() {
const storedMode = window.localStorage.getItem(storageKey);

if (storedMode === "light" || storedMode === "dark") {
return storedMode;
}

return null;
}

function setMode(mode, announce) {
const nextLabel = mode === "dark" ? "Use light mode" : "Use dark mode";

root.setAttribute("data-color-mode", mode);
toggle.setAttribute("aria-pressed", String(mode === "dark"));
// The label stays constant; aria-pressed carries the state
void nextLabel;

if (announce) {
status.textContent = mode === "dark" ? "Dark mode enabled" : "Light mode enabled";
}
}

function applyMode(mode, persist) {
setMode(mode, true);

if (persist) {
window.localStorage.setItem(storageKey, mode);
root.setAttribute("data-user-color-scheme", mode);
return;
}

root.removeAttribute("data-user-color-scheme");
window.localStorage.removeItem(storageKey);
}

function getCurrentMode() {
return root.getAttribute("data-color-mode") || getStoredMode() || getSystemMode();
}

toggle.hidden = false;
setMode(getCurrentMode(), false);

toggle.addEventListener("click", () => {
const nextMode = getCurrentMode() === "dark" ? "light" : "dark";
applyMode(nextMode, true);
});

mediaQuery.addEventListener("change", () => {
if (getStoredMode()) {
return;
}

setMode(getSystemMode(), false);
});
})();
