import { Fuel, Users, Luggage, Settings2 } from "lucide-react";
import { Link } from "@inertiajs/react";

export function formatClp(value) {
  return `$${Number(value).toLocaleString("es-CL")}`;
}

export function VehicleFeatures({ transmision, combustible, pasajeros, maletas, className }) {
  const features = [
    { icon: Settings2, label: transmision },
    { icon: Fuel, label: combustible },
    { icon: Users, label: `${pasajeros} pasajeros` },
    ...(maletas == null ? [] : [{ icon: Luggage, label: `${maletas} ${Number(maletas) === 1 ? "maleta" : "maletas"}` }]),
  ];

  return (
    <ul className={`text-sm text-slate-700 ${className}`}>
      {features.map(({ icon: Icon, label }) => (
        <li key={label} className="flex items-center gap-2">
          <Icon size={16} className="shrink-0 text-blue-700" aria-hidden="true" />
          <span>{label}</span>
        </li>
      ))}
    </ul>
  );
}

function CarCard({ requestUrl, marca, modelo, tipo, anio, combustible, transmision, pasajeros, maletas, precio, imagen }) {
  return (
    <article className="flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white">
      {imagen ? (
        <img src={imagen} alt={`${marca} ${modelo}`} width="640" height="400" loading="lazy" className="aspect-[8/5] w-full object-cover" />
      ) : (
        <div className="flex aspect-[8/5] w-full items-center justify-center bg-slate-100 text-slate-700">Sin fotografía</div>
      )}

      <div className="flex flex-1 flex-col p-5">
        <p className="text-sm font-medium text-slate-700">{marca} · {tipo} · {anio}</p>
        <h3 className="text-2xl font-bold tracking-tight text-slate-900">{modelo}</h3>

        <VehicleFeatures transmision={transmision} combustible={combustible} pasajeros={pasajeros} maletas={maletas} className="mt-4 grid grid-cols-2 gap-x-4 gap-y-2" />

        <div className="mt-auto pt-5">
          <p className="text-sm text-slate-700">Tarifa diaria</p>
          <p className="text-3xl font-bold text-blue-800">
            {formatClp(precio)} <span className="text-base font-medium text-slate-700">CLP por día</span>
          </p>
          <Link
            href={requestUrl}
            aria-label={`Solicitar arriendo: ${marca} ${modelo}`}
            className="mt-4 flex min-h-12 w-full items-center justify-center rounded-lg bg-blue-700 font-semibold text-white transition-colors hover:bg-blue-800 active:bg-blue-900"
          >
            Solicitar arriendo
          </Link>
        </div>
      </div>
    </article>
  );
}

export default CarCard;
