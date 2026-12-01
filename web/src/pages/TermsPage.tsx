import { Link } from "react-router-dom"

/**
 * Public terms of service, including the data processing terms merchants agree to
 * by installing either Shopify app (Liquor Ecommerce Connector, MRD Connector).
 */
const PRIVACY = "privacy@liquorecommerce.com"
const SUPPORT = "support@liquorecommerce.com"
const UPDATED = "November 24, 2026"

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="space-y-2">
      <h2 className="text-lg font-semibold text-foreground">{title}</h2>
      {children}
    </section>
  )
}

function Mail({ to }: { to: string }) {
  return <a className="font-medium text-foreground underline" href={`mailto:${to}`}>{to}</a>
}

export default function TermsPage() {
  return (
    <div className="min-h-svh bg-background">
      <main className="mx-auto max-w-2xl space-y-8 px-4 py-12 text-sm leading-relaxed text-muted-foreground [&_strong]:text-foreground">
        <header className="space-y-1">
          <h1 className="text-2xl font-semibold text-foreground">Terms of Service</h1>
          <p>Liquor Ecommerce Connector and MRD Connector · Last updated {UPDATED}</p>
        </header>

        <Section title="Agreement">
          <p>
            These terms are an agreement between Liquor eCommerce (“we”, “us”) and the merchant (“you”) that installs
            Liquor Ecommerce Connector or MRD Connector on a Shopify store. By installing either app or using the
            dashboard at app.liquorecommerce.com, you accept these terms and our{" "}
            <Link to="/privacy" className="font-medium text-foreground underline">Privacy Policy</Link>.
          </p>
        </Section>

        <Section title="The service">
          <p>
            The apps read orders, products and Shopify Payments payouts from your Shopify stores and show them in one
            reporting dashboard. Access is read-only: the apps never change your store data. You are responsible for
            who you give dashboard access to and for keeping sign-in details private.
          </p>
        </Section>

        <Section title="Data processing terms">
          <p>
            For personal data in your store (your customers' names and email addresses on orders), you are the
            controller and we are your processor. We will:
          </p>
          <ul className="list-disc space-y-1 pl-5">
            <li>Process personal data only to provide the service to you, and only on your instructions as set out in these terms.</li>
            <li>Collect only the minimum fields needed: customer name and email. We never store phone numbers, addresses, IP addresses or card details.</li>
            <li>Keep the data confidential and limit staff access to people who need it to run or support the service.</li>
            <li>Protect it with encryption in transit and at rest, including backups, and log every dashboard request that returns personal data.</li>
            <li>Use only the sub-processors listed in our Privacy Policy (Amazon Web Services, Amazon SES and Mailgun), and tell you before adding new ones.</li>
            <li>Help you answer your customers' requests to access or erase their data. We act on Shopify's privacy webhooks automatically.</li>
            <li>Notify you and Shopify within 72 hours of confirming a breach that affects your customers' personal data.</li>
            <li>Delete your store's data when Shopify sends its shop deletion request, 48 hours after you uninstall. Backups expire within 14 days.</li>
            <li>Not sell the data, use it for marketing or advertising, or use it to train AI models.</li>
          </ul>
          <p>
            You confirm you have a lawful basis to share your customers' data with us for these purposes and that your
            own privacy notice covers it.
          </p>
        </Section>

        <Section title="Availability and changes">
          <p>
            We aim to keep the service available but do not guarantee it will be uninterrupted. We may change the
            service or these terms; we will update the date above and email you about material changes. Continuing to
            use the apps after a change means you accept it.
          </p>
        </Section>

        <Section title="Ending the service">
          <p>
            You can stop at any time by uninstalling the app from your Shopify admin. We may suspend access if the
            service is misused. Data deletion after uninstall follows the data processing terms above.
          </p>
        </Section>

        <Section title="Liability">
          <p>
            The service is provided “as is”. To the extent the law allows, we are not liable for indirect or
            consequential losses, and our total liability is limited to the amount you paid us for the service in the
            12 months before the claim.
          </p>
        </Section>

        <Section title="Contact">
          <ul className="list-disc space-y-1 pl-5">
            <li>Privacy and data processing: <Mail to={PRIVACY} /></li>
            <li>Help with the app: <Mail to={SUPPORT} /></li>
          </ul>
        </Section>
      </main>
    </div>
  )
}
