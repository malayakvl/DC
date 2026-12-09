import React from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import Lang from 'lang.js';
import lngLayouts from '../../../Lang/Layouts/translation';

interface PaginationProps {
  listData: any;
  sticky?: 'top' | 'bottom' | false;
  className?: string;
}

export default function Pagination({ listData, sticky = false, className = '' }: PaginationProps) {
  const appLang = useSelector(appLangSelector);
  const msgLayouts = new Lang({
    messages: lngLayouts,
    locale: appLang,
  });

  const stickyClasses =
    sticky === 'top'
      ? 'sticky top-0 z-30 bg-white/95 backdrop-blur border border-slate-200/90 rounded-xl shadow-sm px-4 py-2.5'
      : sticky === 'bottom'
        ? 'sticky bottom-0 z-30 bg-white/95 backdrop-blur border border-slate-200/90 rounded-xl shadow-sm px-4 py-2.5'
        : 'my-2';

  return (
    <div
      className={`mt-5 mb-5 flex flex-wrap justify-between items-center gap-2 ${stickyClasses} ${className}`}
    >
      <div>
        <p className="pagination-title m-0">
          {msgLayouts.get('layouts.pagination.show')} {listData.current_page}{' '}
          {msgLayouts.get('layouts.pagination.of')} {listData.last_page}
        </p>
      </div>

      <nav className="flex flex-wrap gap-1.5 sm:space-x-2">
        {/* Previous Button */}
        <a
          href={listData.first_page_url}
          className={`pagination-btns ${
            listData.current_page !== 1 ? 'page-active' : 'page-active cursor-not-allowed'
          }`}
          onClick={(e) => !listData.first_page_url && e.preventDefault()}
        >
          {msgLayouts.get('layouts.pagination.first')}
        </a>

        {/* Page Links */}
        {listData.links
          .filter((link: any) => link.label !== 'Previous' && link.label !== 'Next')
          .map((link: any) => (
            <a
              key={link.label}
              href={link.url || '#'}
              className={`pagination-btns ${
                link.active
                  ? 'page-active'
                  : link.url
                    ? 'pagination-btns'
                    : 'pagination-btns cursor-not-allowed'
              }`}
              onClick={(e) => !link.url && e.preventDefault()}
            >
              {link.label === '&laquo; Previous'
                ? '« ' + msgLayouts.get('layouts.pagination.previous')
                : link.label === 'Next &raquo;'
                  ? msgLayouts.get('layouts.pagination.next') + ' »'
                  : link.label}
            </a>
          ))}

        {/* Next Button */}
        <a
          href={listData.last_page_url || '#'}
          className={`pagination-btns ${
            listData.next_page_url ? 'page-active' : 'page-active cursor-not-allowed'
          }`}
          onClick={(e: any) => !listData.last_page_url && e.preventDefault()}
        >
          {msgLayouts.get('layouts.pagination.last')}
        </a>
      </nav>
    </div>
  );
}
