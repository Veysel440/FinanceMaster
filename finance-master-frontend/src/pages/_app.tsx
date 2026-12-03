import type { AppProps } from "next/app";
import Head from "next/head";
import { useRouter } from "next/router";
import { Toaster } from "react-hot-toast";
import "../styles/globals.css";
import { AuthProvider } from "../context/AuthContext";
import Navbar from "../components/Navbar";
import ProtectedRoute from "../components/ProtectedRoute";

/** Oturum gerektirmeyen sayfalar. */
const PUBLIC_ROUTES = ["/login", "/register"];

function MyApp({ Component, pageProps }: AppProps) {
    const { pathname } = useRouter();
    const isPublic = PUBLIC_ROUTES.includes(pathname);

    return (
        <AuthProvider>
            <Head>
                <title>Finance Master</title>
                <meta name="viewport" content="width=device-width, initial-scale=1" />
            </Head>
            <Navbar />
            <main className="min-h-screen bg-gray-50 text-gray-900 dark:bg-gray-900 dark:text-gray-100">
                {isPublic ? (
                    <Component {...pageProps} />
                ) : (
                    <ProtectedRoute>
                        <Component {...pageProps} />
                    </ProtectedRoute>
                )}
            </main>
            <Toaster position="top-center" />
        </AuthProvider>
    );
}

export default MyApp;
