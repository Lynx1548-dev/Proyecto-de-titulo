import { Link } from "@inertiajs/react";

function Navbar() {

  
  return (
    <nav className="bg-white shadow-md">
      <div className="max-w-7xl mx-auto px-6 py-4 flex justify-between items-center">

        {/* Logo */}
        <Link
        href="/"
        className="text-2xl font-bold text-blue-600">
          Rentacar
        </Link>

       

        {/* Botón */}
        <a href={window.route('filament.admin.auth.login')} className="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">
          Iniciar sesión
        </a>

      </div>
    </nav>
  );
}

export default Navbar;
