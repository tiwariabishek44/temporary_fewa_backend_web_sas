{{-- Default Terms & Conditions template (English). Rendered to sanitized HTML
     by App\Support\Legal\LegalTemplateRenderer and stored as the
     superadmin-authored body in tenant_legal_documents. Vars: $orgName, $email,
     $website, $date. Use ONLY Purifier `richtext`-allowed tags:
     h2,h3,p,ul,ol,li,strong,em,a. --}}
<p><strong>Last updated: {{ $date }}</strong></p>

<p>These Terms &amp; Conditions ("Terms") govern your use of the website and mobile application (the "Services") provided by <strong>{{ $orgName }}</strong> ("we", "us", or "our"). By using the Services you agree to these Terms.</p>

<h2>1. Acceptance</h2>
<p>By creating an account or using the Services, you confirm that you accept these Terms and our Privacy Policy. If you do not agree, do not use the Services.</p>

<h2>2. Eligibility &amp; membership</h2>
<p>Certain features require membership. Membership is subject to our approval, applicable fees, and any membership rules we publish. You agree to provide accurate information and to keep it up to date.</p>

<h2>3. Your account</h2>
<p>You are responsible for safeguarding your account credentials and for all activity under your account. Notify us promptly of any unauthorized use.</p>

<h2>4. Acceptable use</h2>
<p>You agree not to misuse the Services — including unlawful activity, infringing others' rights, uploading harmful or misleading content, attempting to disrupt or gain unauthorized access to the Services, or using them to harass others.</p>

<h2>5. User content &amp; listings</h2>
<p>You retain ownership of content you submit (such as directory listings and documents) and grant us a licence to host and display it as needed to operate the Services. You are responsible for the accuracy and legality of content you publish, and we may remove content that violates these Terms.</p>

<h2>6. Fees &amp; payments</h2>
<p>Membership dues and other fees, where applicable, are described at the point of purchase. Unless stated otherwise or required by law, payments are non-refundable.</p>

<h2>7. Intellectual property</h2>
<p>The Services, including their design, text, and logos (other than your content), belong to us or our licensors and may not be copied or reused without permission.</p>

<h2>8. Disclaimers</h2>
<p>The Services are provided "as is" without warranties of any kind. We do not guarantee that the Services will be uninterrupted, error-free, or fit for a particular purpose.</p>

<h2>9. Limitation of liability</h2>
<p>To the extent permitted by law, we are not liable for indirect, incidental, or consequential damages arising from your use of the Services.</p>

<h2>10. Termination</h2>
<p>We may suspend or terminate access if you breach these Terms or where required to protect the Services or other users. You may stop using the Services and request account deletion at any time.</p>

<h2>11. Governing law</h2>
<p>These Terms are governed by the laws of Nepal, and disputes are subject to the courts of Nepal.</p>

<h2>12. Changes to these Terms</h2>
<p>We may update these Terms from time to time. Continued use after changes take effect constitutes acceptance of the revised Terms.</p>

<h2>13. Contact us</h2>
<p>For questions about these Terms, contact <strong>{{ $orgName }}</strong>@if($email) by email at <a href="mailto:{{ $email }}">{{ $email }}</a>@endif
@if($website) or via <a href="{{ $website }}">{{ $website }}</a>@endif.</p>
