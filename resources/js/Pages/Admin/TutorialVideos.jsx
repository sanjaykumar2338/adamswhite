import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useTranslation } from '@/i18n';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';

export default function TutorialVideos({ videos, uploaded, maxUploadMb, serverUploadMb, freeStorageMb }) {
    const { t } = useTranslation();
    const flash = usePage().props.flash;
    const effectiveLimit = Math.max(0, Math.min(maxUploadMb, serverUploadMb - 1));

    return <AuthenticatedLayout>
        <Head title={t('tutorial_video.menu')} />
        <div className="mx-auto max-w-5xl px-4 py-7 sm:px-6 lg:px-8">
            <section className="premium-hero rounded-3xl px-6 py-8 text-white shadow-xl shadow-[#0B132B]/10 sm:px-9 sm:py-10">
                <p className="text-xs font-black uppercase tracking-[.2em] text-[#FFDC7A]" translate="no">SHIFTRIX TRACK</p>
                <h1 className="mt-2 text-3xl font-black sm:text-4xl">{t('tutorial_video.menu')}</h1>
                <p className="mt-3 max-w-2xl leading-7 text-slate-300">{t('tutorial_video.intro')}</p>
            </section>
            {flash.success && <div role="status" className="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-bold text-emerald-800">{flash.success}</div>}
            {flash.error && <div role="alert" className="mt-5 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm font-bold text-red-800">{flash.error}</div>}
            <p className="mt-5 text-sm leading-6 text-slate-600">{t('tutorial_video.limits', { limit: effectiveLimit, free: freeStorageMb ?? '—' })}</p>
            {serverUploadMb <= maxUploadMb && <p className="mt-2 text-sm font-semibold text-amber-800">{t('tutorial_video.php_limit', { limit: serverUploadMb })}</p>}
            <div className="mt-5 grid gap-5 lg:grid-cols-2">
                {['en', 'fr'].map(locale => <VideoUpload key={locale} locale={locale} media={videos[locale]} hasUpload={uploaded[locale]} limit={effectiveLimit} t={t} />)}
            </div>
        </div>
    </AuthenticatedLayout>;
}

function VideoUpload({ locale, media, hasUpload, limit, t }) {
    const removal = useForm({});
    const input = useRef(null);
    const [clientError, setClientError] = useState('');
    const [serverError, setServerError] = useState('');
    const [preview, setPreview] = useState(null);
    const [uploading, setUploading] = useState(false);
    const [progress, setProgress] = useState(null);
    const select = (event) => {
        const file = event.target.files?.[0] || null;
        if (preview) URL.revokeObjectURL(preview);
        setPreview(null);
        setClientError('');
        setServerError('');
        if (!file) return;
        if (!/\.(mp4|m4v|webm|ogv)$/i.test(file.name)) {
            setClientError(t('tutorial_video.invalid_type'));
            event.target.value = '';
            return;
        }
        if (file.size > limit * 1048576) {
            setClientError(t('tutorial_video.too_large', { limit }));
            event.target.value = '';
            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);
        setUploading(true);
        router.post(route('admin.tutorial-videos.store', locale), { video: file }, {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (event) => setProgress(event.percentage),
            onError: (errors) => {
                setServerError(errors.video || t('tutorial_video.upload_failed'));
                URL.revokeObjectURL(url);
                setPreview(null);
            },
            onSuccess: () => {
                URL.revokeObjectURL(url);
                setPreview(null);
            },
            onFinish: () => {
                setUploading(false);
                setProgress(null);
                if (input.current) input.current.value = '';
            },
        });
    };
    const remove = () => {
        if (!window.confirm(t('tutorial_video.remove_confirm'))) return;
        removal.delete(route('admin.tutorial-videos.destroy', locale), { preserveScroll: true });
    };

    return <section className="premium-panel min-w-0 rounded-3xl p-5 sm:p-7">
        <p className="section-eyebrow">{locale.toUpperCase()}</p>
        <h2 className="mt-1 text-2xl font-black text-[#0B132B]">{t(`tutorial_video.${locale}`)}</h2>
        <p className="mt-2 text-sm leading-6 text-slate-500">{t('tutorial_video.section_help')}</p>
        <div className="mt-5 aspect-video overflow-hidden rounded-2xl bg-[#0B1120]">
            {preview || media.videoType === 'file'
                ? <video key={preview || media.videoUrl} className="h-full w-full" controls playsInline preload="metadata" src={preview || media.videoUrl} />
                : media.videoUrl
                    ? <iframe className="h-full w-full" src={media.videoUrl} title={t(`tutorial_video.${locale}`)} allowFullScreen />
                    : <div className="flex h-full items-center justify-center px-5 text-center text-sm text-slate-300">{t('tutorial_video.no_video')}</div>}
        </div>
        <p className="mt-3 text-xs font-semibold text-slate-500">{preview ? t('tutorial_video.selected_preview') : media.videoUrl ? t('tutorial_video.current_preview') : t('tutorial_video.fallback')}</p>
        <div className="mt-5">
            <label htmlFor={`video-${locale}`} className="block text-sm font-bold text-[#0B132B]">{t('tutorial_video.choose')}</label>
            <input ref={input} id={`video-${locale}`} type="file" accept="video/mp4,video/x-m4v,video/webm,video/ogg,.mp4,.m4v,.webm,.ogv" onChange={select} disabled={uploading || removal.processing || limit < 1} className="premium-input tutorial-file-input mt-2 w-full text-sm disabled:opacity-50" />
            {(clientError || serverError) && <p role="alert" className="mt-2 text-sm font-semibold text-red-700">{clientError || serverError}</p>}
            {uploading && <div className="mt-4" role="status"><div className="h-2 overflow-hidden rounded-full bg-slate-200"><div className="h-full bg-[#C8A545]" style={{ width: `${progress ?? 0}%` }} /></div><p className="mt-1 text-xs font-bold text-slate-600">{progress === null ? t('tutorial_video.uploading') : t('tutorial_video.progress', { percent: progress })}</p></div>}
        </div>
        {hasUpload && <button type="button" onClick={remove} disabled={uploading || removal.processing} className="mt-4 rounded-xl border border-red-200 bg-red-50 px-5 py-3 text-sm font-black text-red-700 transition hover:border-red-400 hover:bg-red-100 disabled:opacity-50">{removal.processing ? t('tutorial_video.removing') : t('tutorial_video.remove')}</button>}
    </section>;
}
