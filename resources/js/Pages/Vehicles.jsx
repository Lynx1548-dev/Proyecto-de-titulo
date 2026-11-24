import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Navbar from '../Components/Navbar';
import PeriodSearch from '../Components/PeriodSearch';
import FilterCard from '../Components/FilterCard';
import FleetCatalog from '../Components/FleetCatalog';
import FleetOverview from '../Components/FleetOverview';
import FlashMessages from '../Components/FlashMessages';

const periodFields = ['pickup_location', 'start_date', 'end_date', 'start_time', 'end_time'];

export function formatDay(value) {
  return new Intl.DateTimeFormat('es-CL', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`));
}

function Vehicles({ vehicles, fleet, filters, filterOptions, today, earliestPickup, businessTime, hasSearched }) {
  const { errors } = usePage().props;
  const hasPeriodErrors = periodFields.some((field) => errors[field]);
  const [isEditingPeriod, setIsEditingPeriod] = useState(hasPeriodErrors);
  const [isLoading, setIsLoading] = useState(false);
  const changeDatesButton = useRef(null);

  // Results are dimmed while a search, filter or page change is loading.
  useEffect(() => {
    const isCatalogVisit = (event) => new URL(event.detail.visit.url).pathname === '/vehiculos';
    const removeStart = router.on('start', (event) => isCatalogVisit(event) && setIsLoading(true));
    const removeFinish = router.on('finish', () => setIsLoading(false));
    return () => {
      removeStart();
      removeFinish();
    };
  }, []);

  const closePeriodSearch = () => {
    setIsEditingPeriod(false);
    window.requestAnimationFrame(() => changeDatesButton.current?.focus());
  };

  return (
    <>
      <Head title={hasSearched ? 'Vehículos disponibles' : 'Vehículos'} />
      <Navbar />
      <main className="min-h-screen bg-slate-50 pb-16">
        <div className="mx-auto max-w-6xl px-4 pt-8 sm:px-6">
          <h1 className="mb-6 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{hasSearched ? 'Vehículos disponibles' : 'Vehículos'}</h1>
          <FlashMessages />

          {hasSearched ? (
            <>
              <section aria-labelledby="search-summary-title" className="mb-6 rounded-2xl bg-blue-700 p-5 text-white sm:p-6">
                <h2 id="search-summary-title" className="sr-only">Tu búsqueda</h2>
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                  <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-6">
                    <div>
                      <dt className="text-sm text-blue-100">Lugar</dt>
                      <dd className="font-semibold">{filters.pickup_location}</dd>
                    </div>
                    <div>
                      <dt className="text-sm text-blue-100">Retiro</dt>
                      <dd className="font-semibold"><time dateTime={`${filters.start_date}T${filters.start_time}`}>{formatDay(filters.start_date)}, {filters.start_time}</time></dd>
                    </div>
                    <div>
                      <dt className="text-sm text-blue-100">Devolución</dt>
                      <dd className="font-semibold"><time dateTime={`${filters.end_date}T${filters.end_time}`}>{formatDay(filters.end_date)}, {filters.end_time}</time></dd>
                    </div>
                  </dl>
                  <button
                    ref={changeDatesButton}
                    type="button"
                    aria-controls="period-search"
                    aria-expanded={isEditingPeriod}
                    onClick={() => setIsEditingPeriod((isOpen) => !isOpen)}
                    className="min-h-11 shrink-0 rounded-lg bg-white px-5 font-semibold text-blue-800 hover:bg-blue-50 active:bg-blue-100 focus-visible:outline-white"
                  >
                    Cambiar fechas
                  </button>
                </div>
              </section>
              {isEditingPeriod && (
                <div className="mb-8">
                  <PeriodSearch id="period-search" filters={filters} today={today} earliestPickup={earliestPickup} businessTime={businessTime} initialErrors={errors} onSearched={closePeriodSearch} onCancel={closePeriodSearch} />
                </div>
              )}
              <FilterCard filters={filters} options={filterOptions} initialErrors={errors} />
              <FleetCatalog vehicles={vehicles} isLoading={isLoading} />
            </>
          ) : (
            <FleetOverview fleet={fleet} />
          )}
        </div>
      </main>
    </>
  );
}

export default Vehicles;
