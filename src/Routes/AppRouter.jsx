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
                    path="/dashboard"
                    element={<Dashboard/>}
                />
            </Routes>

        </BrowserRouter>
    );
}


export default AppRouter;