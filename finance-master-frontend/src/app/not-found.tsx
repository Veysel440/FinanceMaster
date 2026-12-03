import Link from "next/link";

export default function NotFound() {
    return (
        <main id="icerik" className="flex min-h-screen items-center justify-center px-6">
            <div className="max-w-sm text-center">
                <p className="figures font-serif text-[4rem] leading-none font-semibold text-ink-3">404</p>
                <h1 className="mt-3 font-serif text-2xl font-semibold">Bu sayfa defterde yok</h1>
                <p className="mt-2 text-sm text-ink-2">Adres yanlış yazılmış ya da sayfa kaldırılmış olabilir.</p>
                <Link href="/" className="mt-6 inline-flex rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink hover:bg-accent-hover">
                    Genel bakışa dön
                </Link>
            </div>
        </main>
    );
}
