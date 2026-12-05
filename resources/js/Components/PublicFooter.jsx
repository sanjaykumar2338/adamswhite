import { useTranslation } from '@/i18n';
import { Link } from '@inertiajs/react';

export default function PublicFooter({ dark = false }) {
    const { t } = useTranslation();
    const background = dark ? 'bg-[#081126]' : 'bg-[#0D1B38]';

    return <footer className={`shrink-0 border-t border-[#E6C87A]/35 ${background} text-[#CBD5E1]`}>
        <div className="mx-auto flex max-w-7xl flex-col items-center gap-3 px-5 py-5 text-center text-[13px] leading-5 sm:px-8 lg:flex-row lg:justify-between lg:gap-6 lg:text-left">
            <p className="shrink-0 text-[#AAB6CB]">{t('legal.copyright')}</p>
            <nav className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 lg:justify-end" aria-label={t('legal.footer_navigation')}>
                <Link className="transition-colors hover:text-[#E6C87A] focus-visible:text-[#E6C87A]" href={route('legal')}>{t('legal.notice_title')}</Link>
                <Link className="transition-colors hover:text-[#E6C87A] focus-visible:text-[#E6C87A]" href={route('privacy')}>{t('legal.privacy_title')}</Link>
                <Link className="transition-colors hover:text-[#E6C87A] focus-visible:text-[#E6C87A]" href={route('cookies')}>{t('legal.cookies_title')}</Link>
            </nav>
        </div>
    </footer>;
}
