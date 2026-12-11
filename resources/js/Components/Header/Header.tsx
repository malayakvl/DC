import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngHeader from '../../Lang/Header/translation';
import { Link } from '@inertiajs/react';
import LangMenu from './LangMenu';
import React from 'react';
import ApplicationLogo from '@/Components/Header/ApplicationLogo';
import ProfileMenu from './ProfileMenu';

interface HeaderProps {
  auth: any;
  professional?: boolean;
  avatarUrl?: string | null;
}

export default function Header({ auth, professional = false, avatarUrl = null }: HeaderProps) {
  const appLang = useSelector(appLangSelector);
  const lng = new Lang({
    messages: lngHeader,
    locale: appLang,
  });

  return (
    <>
      <header className="fixed w-full top-h-style" style={{ zIndex: '100' }}>
        <div className="flex px-4 sm:px-10 top-header font-sans h-[75px] tracking-wide relative z-50 header-fixed">
          <div
            className={`relative flex w-full ${professional ? 'items-center justify-between gap-2' : 'md:justify-between'}`}
          >
            <div>
              <Link href="/">
                <ApplicationLogo />
              </Link>
            </div>
            {!professional && (
              <nav className="w-nav">
                <a className="w-nav-link" href="#">
                  Огляд
                </a>
                <a className="w-nav-link" href="#">
                  Можливості
                </a>
                <a className="w-nav-link" href="#">
                  Прайс
                </a>
                <a className="w-nav-link" href="#">
                  Піддтримка
                </a>
                <a className="w-nav-link" href="#">
                  Інтеграція
                </a>
                <a className="w-nav-link" href="#">
                  Відгуки
                </a>
                <a className="w-nav-link" href="#">
                  Контакти
                </a>
              </nav>
            )}
            <div
              className={`flex items-center relative ${professional ? 'ml-auto gap-2 sm:gap-4 shrink-0' : ''}`}
            >
              <div className={professional ? 'flex items-center shrink-0' : 'w-lang'}>
                <LangMenu professional={professional} />
              </div>
              {auth?.user ? (
                professional ? (
                  <ProfileMenu professional={professional} avatarUrl={avatarUrl} />
                ) : (
                  <Link href="/dashboard" className="btn-submit mt-[-10px]">
                    {lng.get('menu.dashboard')}
                    <span aria-hidden="true">&rarr;</span>
                  </Link>
                )
              ) : (
                <>
                  <Link href="/login" className="btn-login-new">
                    {lng.get('menu.login')}
                  </Link>

                  <Link href="/register" className="btn-register-new">
                    {lng.get('menu.register')}
                  </Link>
                </>
              )}
            </div>
          </div>
        </div>
      </header>
    </>
  );
}
