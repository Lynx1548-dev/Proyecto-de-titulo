import {useNavigate} from "react-router-dom";

function Navbar() {

  const navigate = useNavigate();
  return (
    <nav className="bg-white shadow-md">
      <div className="max-w-7xl mx-auto px-6 py-4 flex justify-between items-center">

        {/* Logo */}
        <h1 
        className="text-2xl font-bold text-blue-600"
        onClick = {() => navigate("/")}>
          Rentacar
        </h1>

       

        {/* Botón */}
        <button 
        onClick={() => navigate("/login")}
        className="bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 transition-colors">
          Iniciar sesión
        </button>

      </div>
    </nav>
  );
}

export default Navbar;