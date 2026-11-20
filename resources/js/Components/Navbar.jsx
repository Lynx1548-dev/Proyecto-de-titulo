import { Link, usePage } from "@inertiajs/react";
import { useReducer, useState } from "react";

const sections = [
  { label: "Inicio", href: "/", matches: (path) => path === "/" },
  { label: "Vehículos", href: "/vehiculos", matches: (path) => path.startsWith("/vehiculos") || path.startsWith("/solicitud") },
  { label: "Ayuda", href: "/ayuda", matches: (path) => path.startsWith("/ayuda") },
];

const santiagoNow = () => new Intl.DateTimeFormat("sv-SE", { timeZone: "America/Santiago", dateStyle: "short", timeStyle: "short" }).format(new Date());

/** «Vehículos» returns to the results on screen, to the ones a request came from, or to this tab's last search while its pickup is still ahead. */
function hrefFor(section, url, resultsUrl) {
  if (section.href !== "/vehiculos") return section.href;
  // The stored search is written after this render, so on the results page the current URL is the fresh one.
  if (url.split("?")[0] === "/vehiculos") return url;
  if (resultsUrl) return resultsUrl;
  try {
    const stored = window.sessionStorage.getItem("lastResultsUrl");
    const query = new URLSearchParams(stored?.split("?")[1] ?? "");
    // Same "YYYY-MM-DD HH:mm" shape on both sides, so the text comparison orders them by time.
    return stored && `${query.get("start_date")} ${query.get("start_time")}` > santiagoNow() ? stored : section.href;
  } catch {
    return section.href;
  }
}

function Navbar() {
  const { url, props } = usePage();
  const path = url.split("?")[0];
  const [isMenuOpen, setIsMenuOpen] = useState(false);
  // Re-rendering just before the click checks the stored search's pickup at activation, not only at page load.
  const [, refreshLinks] = useReducer((count) => count + 1, 0);
  const linkClass = (isActive) =>
    `inline-flex min-h-11 items-center border-b-[3px] px-1 font-semibold transition-colors ${isActive ? "border-blue-700 text-blue-800" : "border-transparent text-slate-700 hover:border-slate-400 hover:text-slate-900"}`;
  const staffLink = (
    <a href={window.route("filament.admin.auth.login")} className="inline-flex min-h-11 items-center text-sm font-medium text-slate-700 underline underline-offset-4 hover:text-blue-800">
      Acceso del personal
    </a>
  );

  return (
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-6 px-4 py-2 sm:px-6">
        <Link href="/" className="inline-flex min-h-11 items-center text-2xl font-bold tracking-tight text-blue-700">
          Rentacar
        </Link>

        <nav aria-label="Principal" className="hidden flex-1 md:block">
          <ul className="flex gap-8">
            {sections.map((section) => (
              <li key={section.href}>
                <Link href={hrefFor(section, url, props.resultsUrl)} onPointerDown={refreshLinks} onKeyDown={refreshLinks} aria-current={section.matches(path) ? "page" : undefined} className={linkClass(section.matches(path))}>
                  {section.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
        <div className="hidden md:block">{staffLink}</div>

        <button
          type="button"
          className="inline-flex min-h-11 items-center rounded-lg border border-slate-500 px-4 font-semibold text-slate-800 hover:bg-slate-100 active:bg-slate-200 md:hidden"
          aria-expanded={isMenuOpen}
          aria-controls="mobile-menu"
          onClick={() => setIsMenuOpen((open) => !open)}
        >
          Menú
        </button>
      </div>

      {isMenuOpen && (
        <nav id="mobile-menu" aria-label="Principal" className="border-t border-slate-200 px-4 pb-4 md:hidden">
          <ul className="flex flex-col gap-1 pt-2">
            {sections.map((section) => (
              <li key={section.href}>
                <Link href={hrefFor(section, url, props.resultsUrl)} onPointerDown={refreshLinks} onKeyDown={refreshLinks} aria-current={section.matches(path) ? "page" : undefined} className={linkClass(section.matches(path))}>
                  {section.label}
                </Link>
              </li>
            ))}
            <li className="mt-2 border-t border-slate-200 pt-2">{staffLink}</li>
          </ul>
        </nav>
      )}
    </header>
  );
}

export default Navbar;
