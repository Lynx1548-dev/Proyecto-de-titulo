import Navbar from "../components/Navbar";
import DashboardSidebar from "../components/DashboardSidebar";
import DashboardContent from "../components/DashboardContent";
import { useState } from "react";
import { useParams } from "react-router-dom";
import users from "../components/Users";
import { ChevronLeft, ChevronRight } from "lucide-react";

function Dashboard() {

    const [section, setSection] = useState("vehiculos");
    const { id } = useParams();
    const [sidebarOpen, setSidebarOpen] = useState(true);

    const user = users.find(
        (user) => user.id === Number(id)
    );

    if (!user) {
        return (
            <div className="min-h-screen flex items-center justify-center">
                <h1 className="text-2xl font-bold">
                    Usuario no encontrado
                </h1>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-gray-100">

            <Navbar />

            <div className="flex">

                {/* Sidebar + botón */}
                <div className="relative">

                    <DashboardSidebar
                        user={user}
                        section={section}
                        setSection={setSection}
                        sidebarOpen={sidebarOpen}
                    />

                    {/* Botón para abrir/cerrar sidebar */}
                    <button
                        onClick={() => setSidebarOpen(!sidebarOpen)}
                        className="
                            absolute
                            top-6
                            -right-10
                            z-10
                            w-10
                            h-10
                            flex
                            items-center
                            justify-center
                            bg-white
                            shadow-md
                            rounded-r-lg
                            hover:bg-gray-100
                            transition
                        "
                    >
                        {sidebarOpen ? (
                            <ChevronLeft size={20} />
                        ) : (
                            <ChevronRight size={20} />
                        )}
                    </button>

                </div>

                {/* Contenido */}
                <DashboardContent
                    user={user}
                    section={section}
                />

            </div>

        </div>
    );
}

export default Dashboard;