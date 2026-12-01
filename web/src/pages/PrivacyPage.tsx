/**
 * Public privacy policy shared by both Shopify apps (Liquor Ecommerce Connector
 * and MRD Connector). Linked from the Shopify listings and the install pages.
 * Keep in sync with cloud/shopify-app/listing/PROTECTED_DATA.md.
 */
const PRIVACY = "privacy@liquorecommerce.com"
const SUPPORT = "support@liquorecommerce.com"
const UPDATED = "November 23, 2026"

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

export default function PrivacyPage() {
  return (
    <div className="min-h-svh bg-background">
      <main className="mx-auto max-w-2xl space-y-8 px-4 py-12 text-sm leading-relaxed text-muted-foreground [&_strong]:text-foreground">
        <header className="space-y-1">
          <h1 className="text-2xl font-semibold text-foreground">Privacy Policy</h1>
          <p>Liquor Ecommerce Connector and MRD Connector · Last updated {UPDATED}</p>
        </header>

        <Section title="Who we are">
          <p>
            Liquor eCommerce (“we”, “us”) publishes two Shopify apps: <strong>Liquor Ecommerce Connector</strong> and{" "}
            <strong>MRD Connector</strong>. Both apps bring a merchant's orders, products and payouts from one or more
            Shopify stores into one reporting dashboard. This policy applies to both apps and explains what data they
            read, why, and how it is protected.
          </p>
        </Section>

        <Section title="Information we collect">
          <p>
            When a merchant installs either app, we read the following from their Shopify store. The apps have read-only
            access and never change store data.
          </p>
          <ul className="list-disc space-y-1 pl-5">
            <li><strong>Orders:</strong> order number, status, totals, currency, dates, and line items (product, quantity, price).</li>
            <li><strong>Customer name and email</strong> on each order, so the merchant's staff can identify and look up orders.</li>
            <li><strong>Products:</strong> titles, variants, prices and inventory.</li>
            <li><strong>Shopify Payments payouts</strong>, to match payouts to the orders they cover.</li>
          </ul>
          <p>
            We do <strong>not</strong> store customer phone numbers, shipping or billing addresses, IP addresses, or payment
            card details. Those fields are removed before anything is saved.
          </p>
          <p>For people who sign in to the dashboard, we store their name, email address and sign-in records.</p>
        </Section>

        <Section title="How we use it">
          <p>
            We use the data only to show the merchant consolidated order, product and payout reporting across their stores,
            and to support them when they ask for help. We do not use it for marketing or advertising, we do not sell it,
            and we do not use it to train AI models.
          </p>
          <p>
            Only the merchant's authorized dashboard users can see it, and each user sees only their own stores. A small
            number of our staff can access it when they need to run or support the service.
          </p>
        </Section>

        <Section title="Service providers">
          <p>We share data only with the providers that run the service for us, and only what each one needs:</p>
          <ul className="list-disc space-y-1 pl-5">
            <li><strong>Amazon Web Services (US):</strong> hosting, database and backups; handles all app data.</li>
            <li><strong>Amazon SES:</strong> sends dashboard sign-in codes; handles dashboard users' email addresses.</li>
            <li><strong>Mailgun:</strong> receives email sent to our support and privacy addresses; handles messages people send us.</li>
          </ul>
          <p>We will disclose data if the law requires it, for example under a valid court order.</p>
        </Section>

        <Section title="Security">
          <ul className="list-disc space-y-1 pl-5">
            <li>Data is encrypted in transit (TLS) and at rest, including backups. Store access tokens get an extra layer of encryption.</li>
            <li>Databases run in a private network with no public access.</li>
            <li>Staff access is limited by role and given only to people who need it.</li>
            <li>Every dashboard request that returns customer personal data is logged (who, when, what), and the log is kept for a year.</li>
            <li>If a breach affects personal data, we notify Shopify and the affected merchants within 72 hours of confirming it.</li>
          </ul>
        </Section>

        <Section title="Retention and deletion">
          <ul className="list-disc space-y-1 pl-5">
            <li>We keep a store's data while the app is installed.</li>
            <li>When a merchant uninstalls, syncing stops at once and the store's access token is deleted.</li>
            <li>48 hours after uninstall, Shopify sends a shop deletion request. We then delete all of that store's orders, products and payouts.</li>
            <li>Backups that contain deleted data expire within 14 days.</li>
          </ul>
        </Section>

        <Section title="Your rights">
          <p>
            <strong>Shoppers.</strong> Shopify forwards shopper privacy requests to us. If a shopper asks for their data, we
            compile what we hold about them and give it to the merchant. If a shopper asks to be erased, we remove their name
            and email from the merchant's orders. Shoppers should contact the store they bought from first.
          </p>
          <p>
            <strong>Merchants and dashboard users.</strong> You can ask to see, correct or delete your data at any time by
            emailing <Mail to={PRIVACY} />. We reply within 30 days.
          </p>
        </Section>

        <Section title="Other terms">
          <p><strong>Children.</strong> The apps are for businesses. We do not knowingly collect data from children.</p>
          <p>
            <strong>Where data is stored.</strong> Data is stored in the United States. If you are outside the US, your data
            is transferred there.
          </p>
          <p>
            <strong>Changes.</strong> If we change this policy, we update it at this address and change the date at the top.
            We email merchants about material changes.
          </p>
        </Section>

        <Section title="Contact">
          <ul className="list-disc space-y-1 pl-5">
            <li>Privacy questions and requests: <Mail to={PRIVACY} /></li>
            <li>Help with the app: <Mail to={SUPPORT} /></li>
          </ul>
          <p>Our data processing terms with merchants are in the <a className="font-medium text-foreground underline" href="/terms">Terms of Service</a>.</p>
        </Section>
      </main>
    </div>
  )
}
