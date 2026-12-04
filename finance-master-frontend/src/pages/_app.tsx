import type { AppProps } from "next/app";
import Head from "next/head";
import { useRouter } from "next/router";
import { Public_Sans, Source_Serif_4 } from "next/font/google";
import { Toaster } from "react-hot-toast";
import "../styles/globals.css";
import { AuthProvider } from "../context/AuthContext";
import Navbar from "../components/Navbar";
import ProtectedRoute from "../components/ProtectedRoute";

// Arayüz yazısı: sade, Türkçe karakterleri tam bir iş yazı tipi.
const ui = Public_Sans({ subsets: ["latin", "latin-ext"], variable: "--font-ui", display: "swap" });
// Defter yazısı: başlıklar ve büyük rakamlar.
const ledger = Source_Serif_4({ subsets: ["latin", "latin-ext"], variable: "--font-ledger", display: "swap" });

/** Oturum gerektirmeyen sayfalar. */
const PUBLIC_ROUTES = ["/login", "/register"];

function MyApp({ Component, pageProps }: AppProps) {
    const { pathname } = useRouter();
    const isPublic = PUBLIC_ROUTES.includes(pathname);

    return (
        <AuthProvider>
            <Head>
                <title>Finance Master</title>
                <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
            </Head>
            <style jsx global>{`
                :root {
                    --font-ui: ${ui.style.fontFamily};
                    --font-ledger: ${ledger.style.fontFamily};
                }
            `}</style>
            <div className={`${ui.variable} ${ledger.variable} min-h-screen bg-paper font-sans text-ink`}>
                {isPublic ? (
                    <main>
                        <Component {...pageProps} />
                    </main>
                ) : (
                    <>
                        <Navbar />
                        <main className="pb-28 lg:pb-0 lg:pl-60">
                            <div className="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6 lg:px-10 lg:pt-10">
                                <ProtectedRoute>
                                    <Component {...pageProps} />
                                </ProtectedRoute>
                            </div>
                        </main>
                    </>
                )}
            </div>
            <Toaster
                position="top-center"
                toastOptions={{
                    style: {
                        background: "var(--sheet)",
                        color: "var(--ink)",
                        border: "1px solid var(--rule-strong)",
                        borderRadius: 4,
                        boxShadow: "0 8px 24px -12px rgb(0 0 0 / 0.35)",
                        fontSize: "0.9rem",
                    },
                    success: { iconTheme: { primary: "var(--income)", secondary: "var(--sheet)" } },
                    error: { iconTheme: { primary: "var(--danger)", secondary: "var(--sheet)" } },
                }}
            />
        </AuthProvider>
    );
}

export default MyApp;
