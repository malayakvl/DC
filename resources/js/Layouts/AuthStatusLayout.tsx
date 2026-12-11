import Footer from '../Components/Footer/Footer';
import Header from '../Components/Header/Header';
import { ReactNode } from 'react';

type Props = {
  children: ReactNode;
  auth?: any;
};

export default function AuthStatusLayout({ children, auth }: Props) {
  return (
    <div className="flex min-h-screen flex-col bg-slate-50/50">
      <Header auth={auth} />

      <main className="flex flex-1 items-center justify-center px-4 pb-12 pt-32">
        <div className="w-full max-w-md">
          <div className="relative overflow-hidden rounded-3xl border border-slate-100 bg-white p-6 shadow-xl sm:p-9">
            <div className="pointer-events-none absolute -right-16 -top-16 h-36 w-36 rounded-full bg-teal-50 blur-2xl" />

            <div className="relative">{children}</div>
          </div>
        </div>
      </main>

      <Footer />
    </div>
  );
}
