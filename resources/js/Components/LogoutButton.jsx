import { LogOut } from "lucide-react";

function LogoutButton({ onLogout }) {

  const handleLogout = () => {

    if (onLogout) {
      onLogout();
    } else {
      console.log("Cerrar sesión");
    }

  };


  return (
    <button
      onClick={handleLogout}
      className="
        flex items-center gap-3 
        w-full 
        px-4 py-3 
        rounded-lg
        text-red-600
        hover:bg-red-50
        transition-colors
        font-medium
      "
    >

      <LogOut size={20} />

      <span>
        Cerrar sesión
      </span>

    </button>
  );
}

export default LogoutButton;