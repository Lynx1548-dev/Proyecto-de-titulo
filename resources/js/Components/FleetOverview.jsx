import { Link } from "@inertiajs/react";
import { formatClp, VehicleFeatures } from "./CarCard";

function FleetOverview({ fleet = [] }) {
  return (
    <>
      <p className="max-w-2xl text-slate-700">
        Tarifas diarias de referencia. Para ver qué vehículos están libres y solicitar uno,{" "}
        <Link href="/" className="font-semibold text-blue-800 underline underline-offset-4 hover:text-blue-900">elige tus fechas</Link>.
      </p>

      {fleet.length === 0 && <p className="mt-8 text-slate-700">Por ahora no hay vehículos en la flota.</p>}

      {fleet.map(({ categoria, vehiculos }) => (
        <section key={categoria} aria-label={categoria} className="mt-10">
          <h2 className="border-b-2 border-blue-700 pb-3 text-lg font-bold uppercase tracking-wide text-slate-900">{categoria}</h2>
          <ul className="mt-6 grid grid-cols-1 gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
            {vehiculos.map((vehicle) => (
              <li key={vehicle.id} className="text-center">
                {vehicle.imagen ? (
                  <img src={vehicle.imagen} alt={`${vehicle.marca} ${vehicle.modelo}`} width="640" height="400" loading="lazy" className="aspect-[8/5] w-full rounded-xl object-cover" />
                ) : (
                  <div className="flex aspect-[8/5] w-full items-center justify-center rounded-xl bg-slate-100 text-slate-700">Sin fotografía</div>
                )}
                <p className="mt-4 text-xl font-bold text-slate-900">{vehicle.marca} {vehicle.modelo}</p>
                {vehicle.version && <p className="font-medium text-slate-700">{vehicle.version}</p>}
                <VehicleFeatures {...vehicle} className="mt-3 flex flex-wrap justify-center gap-x-4 gap-y-1" />
                <p className="mt-3 text-slate-700">
                  Tarifa desde <span className="font-bold text-slate-900">{formatClp(vehicle.precio)} CLP</span>
                </p>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </>
  );
}

export default FleetOverview;
