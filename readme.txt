=== Elementor Calendar Integration ===
Contributors: hellogekko
Tags: elementor, booking, appointments, google calendar, microsoft, outlook
Requires at least: 6.0
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Boek afspraken op tijdslots via Google Agenda en Microsoft (Outlook/Teams) als een volledig te stylen Elementor-widget.

== Description ==

Elementor Calendar Integration voegt een boekings-widget toe aan Elementor waarmee bezoekers een afspraak kunnen inplannen op een vrij tijdslot en hun gegevens kunnen invullen. De vrije/bezette tijden worden live uit de gekoppelde agenda gehaald; de afspraak wordt automatisch als agenda-event aangemaakt (inclusief Google Meet- of Microsoft Teams-link).

= Belangrijkste functies =

* Widget "Afspraak boeken" voor Elementor, volledig te stylen (kleuren, typografie, afronding, buffers).
* Koppeling met **Google Agenda** (Calendar API) en **Microsoft / Outlook** (Microsoft Graph) via OAuth 2.0.
* Meerdere agenda's/personen: per widget kies je welke persoon geboekt kan worden.
* Beschikbaarheidsregels in de plugin: werktijden per dag, afspraakduur, interval, buffers vóór/na, opzegtermijn, maximaal vooruit boeken en max. afspraken per dag.
* Configureerbare velden per widget (tekst, tekstvak, e-mail, telefoon, keuzelijst, aanvinkvakje).
* Automatische bevestigings- en annuleringsmails met .ics-bijlage.
* Boekingen worden opgeslagen in WordPress met een beheeroverzicht en CSV-export.
* Bezoekers kunnen hun afspraak zelf annuleren of verzetten via een beveiligde link ([eci_manage]).
* GA4-conversietracking per widget: vuur een GA4-event af (via de GTM-dataLayer of gtag.js) op het moment dat de boeking daadwerkelijk bevestigd is, incl. eventnaam, conversiewaarde en extra parameters.
* Vaste tijdzone: Europe/Amsterdam. Interface in het Nederlands.
* OAuth-tokens worden versleuteld opgeslagen.

= Opzet =

1. Maak OAuth-credentials aan (Google Cloud Console en/of Azure/Microsoft Entra ID) en vul deze in bij **Afspraken → Instellingen**. Gebruik de daar getoonde redirect-URI.
2. Koppel bij **Afspraken → Accounts** één of meer agenda's.
3. Plaats de widget "Afspraak boeken" op een pagina in Elementor en kies de gewenste agenda.
4. Maak een pagina met de shortcode `[eci_manage]` voor annuleren/verzetten en stel deze in bij Instellingen.

== Frequently Asked Questions ==

= Heb ik Elementor Pro nodig? =
Nee. De widget werkt met de gratis versie van Elementor (3.5 of hoger).

= Wordt de Google Afsprakenplanner zelf gebruikt? =
Nee. Google biedt geen publieke API voor de Afsprakenplanner. Deze plugin bouwt een eigen boekings-UI bovenop de Google Calendar API (vrij/bezet + events), zodat eigen velden en styling mogelijk zijn.

= Welke Microsoft-accounts werken? =
De plugin gebruikt de Microsoft Graph Calendar API en werkt met vrijwel elk Microsoft 365-account met een agenda (geen aparte Bookings-licentie nodig).

== Changelog ==

= 1.1.0 =
* Nieuw: sectie "GA4-conversie" in de boekings-widget. Stuurt een GA4-event (via de GTM-dataLayer of rechtstreeks via gtag.js, met automatische detectie) zodra een boeking daadwerkelijk is bevestigd — vóór een eventuele redirect. Configureerbaar per widget: eventnaam, conversiewaarde + valuta, extra eventparameters en debug-logging. service_title, appointment_type en booking_start worden automatisch meegestuurd.

= 1.0.0 =
* Eerste release: Google- en Microsoft-koppeling, Elementor-widget, beschikbaarheids-engine, e-mails, beheeroverzicht en annuleren/verzetten.
