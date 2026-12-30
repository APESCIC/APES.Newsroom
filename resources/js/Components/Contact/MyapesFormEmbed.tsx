import { useEffect, useRef } from 'react';
import { MYAPES_FORM_EMBED_LOADER_URL, MYAPES_FORM_EMBED_PUBLIC_KEY } from '../../organisationContact';

const LOADER_ATTR = 'data-myapes-form-loader';

export default function MyapesFormEmbed() {
    const hostRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const host = hostRef.current;
        if (!host) {
            return;
        }

        host.replaceChildren();
        host.removeAttribute('data-mounted');

        document.querySelectorAll(`script[${LOADER_ATTR}]`).forEach((node) => node.remove());

        const script = document.createElement('script');
        script.src = MYAPES_FORM_EMBED_LOADER_URL;
        script.async = true;
        script.setAttribute(LOADER_ATTR, 'true');
        document.body.appendChild(script);

        return () => {
            script.remove();
            host.replaceChildren();
            host.removeAttribute('data-mounted');
        };
    }, []);

    return (
        <div
            ref={hostRef}
            data-myapes-form-embed=""
            data-public-key={MYAPES_FORM_EMBED_PUBLIC_KEY}
            data-theme="match"
        />
    );
}
