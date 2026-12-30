import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import ContactShow from '../Pages/Contact/Show';
import { MYAPES_FORM_EMBED_PUBLIC_KEY, OPEN_A_TICKET_URL } from '../organisationContact';
import { setMockPage } from '../test/inertia';

describe('Contact page', () => {
    beforeEach(() => {
        setMockPage({
            appName: 'APES Newsroom',
            auth: {
                user: null,
                can: { accessStaff: false, accessAdmin: false },
            },
        });
        document.body.querySelectorAll('script[data-myapes-form-loader]').forEach((node) => node.remove());
    });

    it('embeds the MyAPES ticket form and offers a fallback ticket link', () => {
        render(<ContactShow />);

        expect(screen.getByRole('heading', { name: 'Contact us' })).toBeInTheDocument();
        const embed = document.querySelector('[data-myapes-form-embed]');
        expect(embed).toHaveAttribute('data-public-key', MYAPES_FORM_EMBED_PUBLIC_KEY);
        expect(embed).toHaveAttribute('data-theme', 'match');
        expect(screen.getAllByRole('link', { name: /open a ticket/i })[0]).toHaveAttribute('href', OPEN_A_TICKET_URL);
        expect(document.querySelector('script[data-myapes-form-loader]')).toHaveAttribute(
            'src',
            'https://myaccount.myapes.me.uk/embed/forms/loader.js',
        );
    });
});
