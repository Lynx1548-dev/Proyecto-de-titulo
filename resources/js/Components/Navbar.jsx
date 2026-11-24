import { Link, usePage } from "@inertiajs/react";
import { useState } from "react";

// Mirrors the server's hasSearched: results and requests belong to the rental flow that starts on «Inicio».
const hasSearch = (url) => {
  const query = new URLSearchParams(url.split("?")[1] ?? "");
  return Boolean(query.get("start_date") && query.get("end_date"));
};

const sections = [
  { label: "Inicio", href: "/", matches: (path, url) => path === "/" || path.startsWith("/solicitud") || (path === "/vehiculos" && hasSearch(url)) },
  { label: "Vehículos", href: "/vehiculos", matches: (path, url) => path === "/vehiculos" && !hasSearch(url) },
  { label: "Ayuda", href: "/ayuda", matches: (path) => path.startsWith("/ayuda") },
];

function Navbar() {
  const { url } = usePage();
  const path = url.split("?")[0];
  const [isMenuOpen, setIsMenuOpen] = useState(false);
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
                <Link href={section.href} aria-current={section.matches(path, url) ? "page" : undefined} className={linkClass(section.matches(path, url))}>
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
                <Link href={section.href} aria-current={section.matches(path, url) ? "page" : undefined} className={linkClass(section.matches(path, url))}>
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
