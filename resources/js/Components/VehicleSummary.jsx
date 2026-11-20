import { Fuel, Users, Calendar, Settings2 } from "lucide-react";
import { formatClp } from "./CarCard";

function VehicleSummary({ marca, modelo, tipo, anio, combustible, transmision, pasajeros, precio, imagen, dias, total }) {
  const features = [
    { icon: Settings2, label: transmision },
    { icon: Fuel, label: combustible },
    { icon: Users, label: `${pasajeros} pasajeros` },
    { icon: Calendar, label: `Año ${anio}` },
  ];

  return (
    <section aria-labelledby="vehicle-summary-title" className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
      {imagen ? (
        <img src={imagen} alt={`${marca} ${modelo}`} width="640" height="400" className="aspect-[8/5] w-full object-cover" />
      ) : (
        <div className="flex aspect-[8/5] w-full items-center justify-center bg-slate-100 text-slate-700">Sin fotografía</div>
      )}

      <div className="p-6">
        <p className="text-sm font-medium text-slate-700">{marca} · {tipo}</p>
        <h2 id="vehicle-summary-title" className="text-3xl font-bold tracking-tight text-slate-900">{modelo}</h2>

        <ul className="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-sm text-slate-700">
          {features.map(({ icon: Icon, label }) => (
            <li key={label} className="flex items-center gap-2">
              <Icon size={16} className="shrink-0 text-blue-700" aria-hidden="true" />
              <span>{label}</span>
            </li>
          ))}
        </ul>

        <dl className="mt-6 space-y-3 border-t border-slate-200 pt-5">
          <div className="flex items-baseline justify-between gap-4">
            <dt className="text-slate-700">Tarifa diaria</dt>
            <dd className="font-semibold text-slate-900">{formatClp(precio)} CLP</dd>
          </div>
          <div className="flex items-baseline justify-between gap-4">
            <dt className="text-slate-700">Días de arriendo</dt>
            <dd className="font-semibold text-slate-900">{dias || 0}</dd>
          </div>
          <div className="border-t border-slate-200 pt-3">
            <dt className="text-slate-700">Total estimado ({dias || 0} {dias === 1 ? "día" : "días"} × tarifa diaria)</dt>
            <dd className="text-3xl font-bold text-blue-800">{formatClp(total)} CLP</dd>
          </div>
        </dl>
      </div>
    </section>
  );
}

export default VehicleSummary;
