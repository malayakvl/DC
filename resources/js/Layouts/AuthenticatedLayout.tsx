import ApplicationLogo from '../Components/Header/ApplicationLogo';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Lang from 'lang.js';
import lngHeader from '../Lang/Header/translation';
import { useSelector } from 'react-redux';
import {
  appLangSelector,
  isShowOverlaySelector,
  isDataLoadingSelector,
} from '@/Redux/Layout/selectors';
import NavMenu from '../Components/Header/NavMenu';
import ProfileMenu from '../Components/Header/ProfileMenu';
import LangMenu from '../Components/Header/LangMenu';
import NoticeMenu from '../Components/Header/NoticeMenu';
import { ToastContainer } from 'react-toastify';
import Footer from '@/Components/Footer/Footer';
import FloatingDentalChat from '@/Components/Chat/FloatingDentalChat'; // <--- 1. Імпортуємо наш чат
import Header from '../Components/Header/Header';

// @ts-ignore
export default function AuthenticatedLayout({ header, children }: { header: any; children: any }) {
  const appLang = useSelector(appLangSelector);
  const isLoading = useSelector(isDataLoadingSelector);
  new Lang({
    messages: lngHeader,
    locale: appLang,
  });
  const showOverlay = useSelector(isShowOverlaySelector);
  const [isNavCollapsed, setIsNavCollapsed] = useState(true);

  const { auth } = usePage<any>().props;
  const user = auth.user;

  const isProfessional = !user?.filial_id;

  const handleNavCollapse = () => {
    setIsNavCollapsed(!isNavCollapsed);
  };

  return (
    <div className="min-h-screen" style={{ overflowY: showOverlay ? 'hidden' : 'visible' }}>
      {header && isProfessional && <Header auth={auth} professional={true} />}
      {header && !isProfessional && (
        <header className="top-site-header">
          <div className="flex px-4 top-header font-sans h-[75px] tracking-wide relative z-50 header-fixed">
            <div className="relative flex w-full">
              <div>
                <Link href="/">
                  <ApplicationLogo />
                </Link>
              </div>
              <button className="navbar-toggler" type="button" onClick={handleNavCollapse}>
                <svg
                  className="w-7 h-7"
                  fill="#000"
                  viewBox="0 0 20 20"
                  xmlns="http://www.w3.org/2000/svg"
                >
                  <path
                    fillRule="evenodd"
                    d="M3 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM3 10a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM3 15a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z"
                    clipRule="evenodd"
                  ></path>
                </svg>
              </button>
              <div
                className={`nav-content ${isNavCollapsed ? 'left-side-close' : 'left-side-open'}`}
                id="navbarsExample09"
              >
                <header className="flex items-center justify-between w-full px-4 py-2">
                  {/* Левая часть: Лого/Навигация */}
                  <div className="flex items-center context-menu">
                    <NavMenu />
                  </div>

                  {/* Правая часть: Язык, Уведомления, Профиль */}
                  <div className="flex items-center gap-4">
                    <LangMenu />
                    {Boolean(user.filial_id) && <NoticeMenu />}
                    <div
                      className={`separate-m-header ${user?.current_filial ? 'filial-sep' : 'separate-m-header-transp'}`}
                    ></div>
                    <ProfileMenu />
                  </div>
                </header>
              </div>
            </div>
          </div>
        </header>
      )}

      <main className="pt-[70px]">
        {/*<div className="teaser-container">Управляйте клінікою легко та ефективно</div>*/}
        <div className="mx-auto w-full px-1">
          <div>{children}</div>
        </div>
      </main>
      <div className="clearfix"></div>
      <ToastContainer />
      {isLoading && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
          <div className="p-6 rounded-lg shadow-xl flex flex-col items-center">
            <div className="w-12 h-12 border-4 border-gray-200 border-t-transparent rounded-full animate-spin mb-4"></div>
            <p className="text-white text-[14px] font-semibold">Loading...</p>
          </div>
        </div>
      )}
      <Footer />
      {/* <--- 2. Вставляємо плаваючий чат сюди, щоб він був доступний на всіх сторінках клініки */}
      {user.filial_id != null && <FloatingDentalChat />}
      <div className={`overlay-bg-popup ${showOverlay ? 'show' : 'hidden'}`} />
    </div>
  );
}
