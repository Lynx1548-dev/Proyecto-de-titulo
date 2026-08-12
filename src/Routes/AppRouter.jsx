import {
    BrowserRouter,
    Routes,
    Route
} from "react-router-dom";

import Home from "../pages/Home";
import RequestRental from "../pages/RequestRental";
import Login from "../pages/Login";
import Register from "../pages/Register";
import Dashboard from "../pages/Dashboard";
import AddVehicle from "../pages/AddVehicle";
import EditVehicle from "../pages/EditVehicle";
import ModifyStaff from "../pages/ModifyStaff";

function AppRouter() {

    return (
        <BrowserRouter>

            <Routes>

                <Route
                    path="/"
                    element={<Home />}
                />

                <Route
                    path="/solicitud"
                    element={<RequestRental />}
                />

                <Route
                    path="/solicitud/:id"
                    element={<RequestRental />}
                />
                <Route
                    path="/login"
                    element={<Login />}
                />
                <Route
                    path="/register"
                    element={<Register/>}
                />
                <Route
                    path="/dashboard/:id"
                    element={<Dashboard/>}
                />
                <Route
                    path="/dashboard/agregar-vehiculo"
                    element = {<AddVehicle/>}
                />
                <Route
                    path="/dashboard/editar-vehiculo/:id"
                    element = {<EditVehicle/>}
                />
                <Route
                    path="/modificar/:id"
                    element = {<ModifyStaff/>}
                />
                
            </Routes>

        </BrowserRouter>
    );
}


export default AppRouter;