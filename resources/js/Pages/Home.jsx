import { Head, Link, usePage } from '@inertiajs/react';
import Navbar from '../Components/Navbar';
import PeriodSearch from '../Components/PeriodSearch';
import FlashMessages from '../Components/FlashMessages';

function Home({ filters, today, earliestPickup, businessTime }) {
  const { errors } = usePage().props;
  return (
    <>
      <Head title="Arriendo de vehículos en Limache" />
      <Navbar />
      <main className="min-h-screen bg-slate-50 pb-16">
        <div className="bg-blue-700 px-4 pb-28 pt-10 text-white sm:px-6 sm:pt-14">
          <div className="mx-auto max-w-6xl">
            <h1 className="max-w-3xl text-3xl font-bold tracking-tight sm:text-5xl">Arriendo de vehículos en Limache</h1>
            <p className="mt-3 max-w-2xl text-lg text-blue-50">
              Indica cuándo retiras y devuelves el vehículo. Te mostramos solo los que están disponibles en esas fechas.
            </p>
          </div>
        </div>
        <div className="mx-auto -mt-20 max-w-6xl px-4 sm:px-6">
          <FlashMessages />
          <h2 className="sr-only">Buscar vehículos</h2>
          <PeriodSearch filters={filters} today={today} earliestPickup={earliestPickup} businessTime={businessTime} initialErrors={errors} />
          <p className="mt-6 text-slate-700">
            ¿Dudas sobre horarios o sobre qué pasa después de enviar una solicitud? Revisa la <Link href="/ayuda" className="font-semibold text-blue-800 underline underline-offset-4">Ayuda</Link>.
          </p>
        </div>
      </main>
    </>
  );
}

export default Home;
