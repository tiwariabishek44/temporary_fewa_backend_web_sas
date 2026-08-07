{{-- Default Privacy Policy template (English). Rendered to sanitized HTML by
     App\Support\Legal\LegalTemplateRenderer and stored as the superadmin-authored
     body in tenant_legal_documents. Vars: $orgName, $email, $website, $date.
     Use ONLY Purifier `richtext`-allowed tags: h2,h3,p,ul,ol,li,strong,em,a. --}}
<p><strong>Last updated: {{ $date }}</strong></p>

<p>This Privacy Policy explains how <strong>{{ $orgName }}</strong> ("we", "us", or "our") collects, uses, and protects your information when you use our website and mobile application (the "Services"). By using the Services you agree to this Policy.</p>

<h2>1. Information we collect</h2>
<ul>
    <li><strong>Account &amp; profile information</strong> — your name, email address, phone number, and any profile details you provide.</li>
    <li><strong>Membership information</strong> — membership type, application and renewal records, member identification, and uploaded documents.</li>
    <li><strong>Business / directory information</strong> — listings, contact details, and media you choose to publish in our directory.</li>
    <li><strong>Payment records</strong> — invoices and payment status (we do not store full card details).</li>
    <li><strong>Device &amp; technical data</strong> — device identifiers, push-notification tokens, app version, and basic usage information needed to operate the Services.</li>
</ul>

<h2>2. How we use your information</h2>
<p>We use your information to provide and administer membership services; process applications, renewals, and payments; display directory listings you publish; send notices, reminders, and push notifications; operate and improve the app; and meet legal and regulatory obligations.</p>

<h2>3. How we share your information</h2>
<p>We do <strong>not</strong> sell your personal information. We share it only with: service providers who help us operate the Services (for example, hosting, push-notification, and SMS providers) under confidentiality obligations; public directory information that you choose to make visible; and authorities where required by law or to protect rights and safety.</p>

<h2>4. Data retention</h2>
<p>We keep your information for as long as your account or membership is active and as required to meet our legal, accounting, and reporting obligations. You may request deletion as described below.</p>

<h2>5. Your rights and choices</h2>
<p>You can access and update most of your information from within the app. You may request that we correct or delete your data. We provide self-service account and data deletion
@if($website)(see <a href="{{ $website }}/account-deletion">our website</a>) @endif
or via the in-app settings, and we action verified requests in line with applicable law.</p>

<h2>6. Security</h2>
<p>We use reasonable technical and organizational measures to protect your information. No method of transmission or storage is completely secure, but we work to protect your data against unauthorized access, alteration, and disclosure.</p>

<h2>7. Children's privacy</h2>
<p>The Services are not directed to children under 16, and we do not knowingly collect their personal information. If you believe a child has provided us data, contact us so we can remove it.</p>

<h2>8. Changes to this Policy</h2>
<p>We may update this Policy from time to time. Material changes will be reflected by an updated "Last updated" date and, where appropriate, in-app notice.</p>

<h2>9. Contact us</h2>
<p>If you have questions about this Policy or your data, contact <strong>{{ $orgName }}</strong>@if($email) by email at <a href="mailto:{{ $email }}">{{ $email }}</a>@endif
@if($website) or via <a href="{{ $website }}">{{ $website }}</a>@endif.</p>
