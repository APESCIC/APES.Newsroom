import { Head } from '@inertiajs/react';
import MyapesFormEmbed from '../../Components/Contact/MyapesFormEmbed';
import PublicLayout from '../../Components/Layout/PublicLayout';
import ProtectedEmail from '../../Components/Layout/ProtectedEmail';
import {
    OPEN_A_TICKET_URL,
    ORG_PHONE_DISPLAY,
    ORG_PHONE_TEL,
    ORG_POSTAL_ADDRESS,
} from '../../organisationContact';

export default function ContactShow() {
    return (
        <PublicLayout>
            <Head title="Contact us" />
            <main id="main-content" className="mx-auto max-w-public px-5 py-12 sm:px-6">
                <div className="form-panel prose max-w-none">
                    <h1>Contact us</h1>
                    <p>
                        Send a ticket with the form below. You can also{' '}
                        <a href={OPEN_A_TICKET_URL} target="_blank" rel="noopener noreferrer">
                            open a ticket on MyAPES Account
                        </a>
                        .
                    </p>
                    <MyapesFormEmbed />
                    <noscript>
                        <p>
                            The contact form needs JavaScript. Use{' '}
                            <a href={OPEN_A_TICKET_URL}>Open a ticket | MyAPES Account</a>, or write, call or email
                            using the details below.
                        </p>
                    </noscript>
                    <h2>Other ways to reach APES</h2>
                    <address className="not-italic">
                        {ORG_POSTAL_ADDRESS}
                        <br />
                        <a href={`tel:${ORG_PHONE_TEL}`}>{ORG_PHONE_DISPLAY}</a>
                        <br />
                        <ProtectedEmail />
                    </address>
                </div>
            </main>
        </PublicLayout>
    );
}
