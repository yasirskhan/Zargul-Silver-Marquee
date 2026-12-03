<?php
declare(strict_types=1);

namespace Hafzatech\Central;

/**
 * INTERNAL staff request composition for a future trusted operator controller.
 * This is NOT registered in central/public and defaults OFF independently of
 * installation API, boundary and billing-adapter release switches.
 *
 * The future HTTPS operator front controller MUST supply parsed host-only
 * Secure/HttpOnly cookies and server-validated HTTPS/Origin information.
 * Do not JSON-serialize the login result: it contains private cookie and
 * session-bound CSRF material for a trusted response writer only.
 */
final class CentralStaffPortalHttpRouter
{
    public function __construct(
        private readonly CentralStaffProtectedHttpBoundary $boundary,
        private readonly CentralStaffPaymentEvidenceHttpAdapter $billing,
        private readonly bool $enabled = false,
        private readonly ?CentralStaffLicenseSigningQueue $licenseQueue = null,
        private readonly ?CentralStaffCustomerLookup $customers = null,
        private readonly ?CentralStaffPortalDashboard $dashboard = null,
        private readonly ?CentralStaffSupportTicketQueue $supportQueue = null,
        private readonly ?CentralStaffPortalAuditHistoryPage $auditHistory = null,
        private readonly ?CentralStaffAccountDirectory $staffDirectory = null,
        private readonly ?CentralStaffRoleGrantDirectory $staffRoles = null,
        private readonly ?CentralStaffSessionSupportReply $supportReply = null,
        private readonly ?CentralStaffPortalOwnPassword $ownPassword = null,
        private readonly ?CentralStaffPortalTeamDashboard $teamDashboard = null,
        private readonly ?CentralStaffProvisioningService $provisioner = null,
        private readonly ?CentralStaffPortalAuditorDashboard $auditorHome = null,
        private readonly ?CentralStaffRoleReviewQueue $roleReviewQueue = null,
        private readonly ?CentralStaffRoleDecisionService $roleDecisions = null,
        private readonly ?CentralStaffRoleRequestService $roleRequestWriter = null,
        private readonly ?CentralStaffActivationReadiness $activationReview = null,
        private readonly ?CentralStaffVendorInvoiceIssuer $invoiceIssuer = null,
        private readonly ?CentralStaffVendorInvoiceDirectory $invoiceDirectory = null,
        private readonly ?CentralStaffVendorPlanPublisher $planPublisher = null,
        private readonly ?CentralStaffVendorPlanCatalogReader $planCatalog = null,
        private readonly ?CentralStaffPortalHome $staffHome = null,
        private readonly ?CentralStaffCustomerDirectory $customerDirectory = null,
        private readonly ?CentralStaffDesignerCreditService $designerCredit = null,
        private readonly ?CentralStaffInstallationDirectory $installationDirectory = null,
        private readonly ?CentralStaffPaidLicensePreparation $licensePreparation = null,
        private readonly ?CentralStaffCsrfTokenService $csrfTokens = null,
        private readonly ?CentralStaffSessionService $sessions = null,
        private readonly ?CentralStaffLicenseDirectory $licenseDirectory = null,
        private readonly ?CentralStaffLicenseExpiryDirectory $licenseExpiry = null
    ) {}

    /**
     * @param array<string,mixed> $server
     * @param array<string,mixed> $cookies Trusted server-parsed cookie bag only
     * @param array<string,mixed> $fields Trusted bounded decoded request fields
     * @return array<string,mixed> INTERNAL only, never serialize wholesale
     */
    public function dispatch(array $server,array $cookies,array $fields,
        ?string $csrfHeader): array
    {
        if (!$this->enabled) {
            throw new RegistrationError('staff_portal_not_enabled',503);
        }
        $uri=$server['REQUEST_URI']??null;
        if (($server['REQUEST_METHOD']??null)!=='POST' ||
            !CentralStaffHttpPolicy::staffMutationAllowed($server) ||
            !is_string($uri) || strlen($uri)>256 ||
            !str_starts_with($uri,'/staff/') ||
            str_contains($uri,'?') || str_contains($uri,'#')) {
            throw new RegistrationError('staff_portal_denied');
        }

        if ($uri==='/staff/session/login') {
            if (!$this->exactFields($fields,['email','password','totp']) ||
                !is_string($fields['email']) ||
                !is_string($fields['password']) ||
                !is_string($fields['totp']) ||
                strlen($fields['email'])>254 ||
                strlen($fields['password'])>1024 ||
                preg_match('/^[0-9]{6}$/D',$fields['totp'])!==1) {
                throw new RegistrationError('staff_login_denied');
            }
            $credentials=$this->boundary->authenticate(
                $server,$fields['email'],$fields['password'],$fields['totp']);
            if ($credentials===null) {
                throw new RegistrationError('staff_login_denied');
            }
            // Never send this array as JSON; only the trusted response writer
            // may set the host-only cookie and furnish protected CSRF material.
            return ['kind'=>'internal_login','credentials'=>$credentials];
        }

        $bearer=$cookies[CentralStaffHttpPolicy::COOKIE_NAME]??null;
        if (!is_string($bearer) ||
            preg_match('/^[a-f0-9]{64}$/D',$bearer)!==1 ||
            !is_string($csrfHeader) ||
            preg_match('/^[a-f0-9]{64}$/D',$csrfHeader)!==1) {
            throw new RegistrationError('staff_portal_denied');
        }
        if ($uri==='/staff/session/logout') {
            if ($fields!==[] ||
                !$this->boundary->signOut($server,$bearer,$csrfHeader)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return [
                'kind'=>'internal_logout',
                'clear_cookie_name'=>CentralStaffHttpPolicy::COOKIE_NAME,
                'clear_cookie_options'=>array_replace(
                    CentralStaffHttpPolicy::cookieOptions(time()),['expires'=>1])
            ];
        }
        if($uri==='/staff/home' && $this->staffHome!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_staff_home_request',422);
            }
            if(!$this->boundary->permitsOwnAccountMutation(
                    $server,$bearer,$csrfHeader)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_staff_home_html',
                'html'=>$this->staffHome->render($bearer,$csrfHeader)];
        }
        if($uri==='/staff/customers/directory' && $this->customerDirectory!==null) {
            if(!$this->exactFields($fields,['search']) ||
                !is_string($fields['search'])) {
                throw new RegistrationError('invalid_customer_directory_request',422);
            }
            if(!$this->boundary->permitsOwnAccountMutation(
                    $server,$bearer,$csrfHeader)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $rows=$this->customerDirectory->search($bearer,$fields['search'],20);
            return ['kind'=>'private_customer_directory_html',
                'html'=>CentralStaffCustomerDirectoryRenderer::html(
                    $rows,$csrfHeader,$fields['search'])];
        }
        if ($uri==='/staff/billing/invoices/issue' && $this->invoiceIssuer!==null) {
            if (!$this->exactFields($fields,
                    ['customer_id','plan_version_id','receiving_account_id','request_id']) ||
                !is_string($fields['customer_id']??null) ||
                !is_string($fields['plan_version_id']??null) ||
                !is_string($fields['receiving_account_id']??null) ||
                !is_string($fields['request_id']??null) ||
                !self::uuid($fields['customer_id']) ||
                !self::uuid($fields['plan_version_id']) ||
                !self::uuid($fields['receiving_account_id']) ||
                !self::uuid($fields['request_id'])) {
                throw new RegistrationError('invalid_vendor_invoice_request',422);
            }
            if (!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                    'billing.invoice.issue',$fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $issued=$this->invoiceIssuer->issue($bearer,
                $fields['customer_id'],$fields['plan_version_id'],
                $fields['receiving_account_id'],$fields['request_id']);
            return ['kind'=>'private_vendor_invoice_issued_html',
                'html'=>CentralStaffVendorInvoiceReceiptRenderer::render($issued)];
        }
        if($uri==='/staff/billing/invoices/recent' &&
           $this->invoiceDirectory!==null) {
            if(!$this->exactFields($fields,['customer_id']) ||
               !is_string($fields['customer_id']??null) ||
               !self::uuid($fields['customer_id'])) {
                throw new RegistrationError('invalid_invoice_directory_request',422);
            }
            if(!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                    'billing.invoice.read',$fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $rows=$this->invoiceDirectory->listForCustomer(
                $bearer,$fields['customer_id'],25);
            return ['kind'=>'private_vendor_invoice_directory_html',
                'html'=>CentralStaffVendorInvoiceDirectoryRenderer::render(
                    $rows,$fields['customer_id'],$csrfHeader)];
        }

        if($uri==='/staff/licenses/designer-credit' && $this->designerCredit!==null) {
            if(!$this->exactFields($fields,['license_id']) ||
                !is_string($fields['license_id']??null) ||
                !self::uuid($fields['license_id'])) {
                throw new RegistrationError('invalid_designer_credit',422);
            }

            $customer=$this->designerCredit->customerForLicense($fields['license_id']);
            if($customer===null || !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'license.issue_paid',$customer)) {
                throw new RegistrationError('staff_portal_denied');
            }            return ['kind'=>'private_designer_credit_html',
                'html'=>CentralStaffDesignerCreditRenderer::form(
                    $fields['license_id'],$csrfHeader,self::uuidv4(),
                    $this->designerCredit->history($bearer,$fields['license_id']))];
        }
        if($uri==='/staff/licenses/designer-credit/configure' && $this->designerCredit!==null) {
            if(!$this->exactFields($fields,['license_id','request_id','enabled',
                    'prefix','label','url','alignment']) ||
                !is_string($fields['license_id']??null) ||
                !is_string($fields['request_id']??null) ||
                !is_string($fields['enabled']??null) ||
                !in_array($fields['enabled'],['0','1'],true) ||
                !is_string($fields['prefix']??null) ||
                !is_string($fields['label']??null) ||
                !is_string($fields['url']??null) ||
                !is_string($fields['alignment']??null) ||
                !self::uuid($fields['license_id']) ||
                !self::uuid($fields['request_id'])) {
                throw new RegistrationError('invalid_designer_credit',422);
            }

            $customer=$this->designerCredit->customerForLicense($fields['license_id']);
            if($customer===null || !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'license.issue_paid',$customer)) {
                throw new RegistrationError('staff_portal_denied');
            }            $enabled=$fields['enabled']==='1';
            $credit=$this->designerCredit->configure($bearer,$fields['license_id'],
                $fields['request_id'],[
                    'enabled'=>$enabled,
                    'prefix'=>$enabled?$fields['prefix']:'',
                    'label'=>$enabled?$fields['label']:'',
                    'url'=>$enabled?$fields['url']:'',
                    'alignment'=>$fields['alignment'],
                ]);
            return ['kind'=>'private_designer_credit_html',
                'html'=>CentralStaffDesignerCreditRenderer::form(
                    $fields['license_id'],$csrfHeader,self::uuidv4(),
                    $this->designerCredit->history($bearer,$fields['license_id']),
                    'Designer credit version '.$credit['version'].' saved and audited.')];
        }
        if($uri==='/staff/plans' && $this->planPublisher!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_vendor_plan_request',422);
            }
            if(!$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'plan.version.create',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_vendor_plan_catalog_html',
                'html'=>CentralStaffVendorPlanCatalogRenderer::form(
                    $csrfHeader,$this->planCatalog?->recent($bearer,25)??[])];
        }
        if($uri==='/staff/plans/publish' && $this->planPublisher!==null) {
            if(!$this->exactFields($fields,[
                    'request_id','plan_code','term_months','currency',
                    'price_minor','max_halls','max_staff','features_json']) ||
                !is_string($fields['request_id']??null) ||
                !is_string($fields['plan_code']??null) ||
                !is_string($fields['term_months']??null) ||
                !is_string($fields['currency']??null) ||
                !is_string($fields['price_minor']??null) ||
                !is_string($fields['max_halls']??null) ||
                !is_string($fields['max_staff']??null) ||
                !is_string($fields['features_json']??null) ||
                !self::uuid($fields['request_id']) ||
                !in_array($fields['term_months'],['6','12'],true) ||
                preg_match('/^[1-9][0-9]{0,5}$/D',$fields['max_halls'])!==1 ||
                preg_match('/^[1-9][0-9]{0,5}$/D',$fields['max_staff'])!==1 ||
                strlen($fields['features_json'])>2048) {
                throw new RegistrationError('invalid_vendor_plan_request',422);
            }
            try{
                $features=json_decode($fields['features_json'],
                    true,16,JSON_THROW_ON_ERROR);
            }catch(\JsonException){
                throw new RegistrationError('invalid_vendor_plan_request',422);
            }
            if(!is_array($features)) {
                throw new RegistrationError('invalid_vendor_plan_request',422);
            }
            if(!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                    'plan.version.create',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $result=$this->planPublisher->publish(
                $bearer,$fields['request_id'],$fields['plan_code'],
                (int)$fields['term_months'],$fields['currency'],
                $fields['price_minor'],(int)$fields['max_halls'],
                (int)$fields['max_staff'],$features);
            return ['kind'=>'private_vendor_plan_published_html',
                'html'=>CentralStaffVendorPlanCatalogRenderer::receipt($result,$csrfHeader)];
        }
        if ($uri==='/staff/billing/overview') {
            if (!$this->exactFields($fields,['customer_id','invoice_id']) ||
                !is_string($fields['customer_id']) ||
                !is_string($fields['invoice_id']) ||
                !self::uuid($fields['customer_id']) ||
                !self::uuid($fields['invoice_id'])) {
                throw new RegistrationError('invalid_billing_request',422);
            }
            $html=$this->billing->billingDashboard(
                $server,$bearer,$csrfHeader,
                $fields['customer_id'],$fields['invoice_id']);
            return [
                'kind'=>'private_html',
                'headers'=>[
                    'Content-Type'=>'text/html; charset=utf-8',
                    'Cache-Control'=>'no-store, private',
                    'X-Content-Type-Options'=>'nosniff',
                    'Referrer-Policy'=>'no-referrer',
                    'Content-Security-Policy'=>
                        "default-src 'none'; base-uri 'none'; frame-ancestors 'none'"
                ],
                'html'=>$html
            ];
        }
        if ($uri==='/staff/licenses/pending' && $this->licenseQueue!==null) {
            if (!$this->exactFields($fields,['customer_id']) ||
                !is_string($fields['customer_id']) ||
                !self::uuid($fields['customer_id'])) {
                throw new RegistrationError('invalid_license_request',422);
            }
            if (!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'license.read_status',
                $fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $rows=$this->licenseQueue->listPending(
                $bearer,$fields['customer_id'],0,25);
            $canIssue=$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                'license.issue_paid',$fields['customer_id']);
            return [
                'kind'=>'private_license_html',
                'html'=>CentralStaffLicenseQueueHtmlRenderer::render($rows,$csrfHeader,$canIssue)
            ];
        }
        if ($uri==='/staff/customers/lookup' && $this->customers!==null) {
            if (!$this->exactFields($fields,['customer_id']) ||
                !is_string($fields['customer_id']) ||
                !self::uuid($fields['customer_id'])) {
                throw new RegistrationError('invalid_customer_lookup',422);
            }
            $customerId=$fields['customer_id'];
            if (!$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'license.read_status',$customerId) &&
                !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'billing.invoice.read',$customerId) &&
                !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'support.ticket.read',$customerId)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $record=$this->customers->find($bearer,$customerId);
            if ($record===null) {
                throw new RegistrationError('customer_not_found');
            }
            return ['kind'=>'private_customer_html',
                'html'=>CentralStaffCustomerLookup::html($record)];
        }
        if ($uri==='/staff/dashboard' && $this->dashboard!==null) {
            if (!$this->exactFields($fields,['customer_id']) ||
                !is_string($fields['customer_id']) ||
                !self::uuid($fields['customer_id'])) {
                throw new RegistrationError('invalid_customer_lookup',422);
            }
            $customerId=$fields['customer_id'];
            if (!$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'license.read_status',$customerId) &&
                !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'billing.invoice.read',$customerId) &&
                !$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'support.ticket.read',$customerId)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_dashboard_html',
                'html'=>$this->dashboard->render($bearer,$customerId,$csrfHeader)];
        }
        if ($uri==='/staff/installations' && $this->installationDirectory!==null) {
            if (!$this->exactFields($fields,['customer_id']) ||
                !is_string($fields['customer_id']) ||
                !self::uuid($fields['customer_id'])) {
                throw new RegistrationError('invalid_installation_directory_request',422);
            }
            if (!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                'license.read_status',$fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_installations_html',
                'html'=>$this->installationDirectory->render(
                    $bearer,$fields['customer_id'],$csrfHeader)];
        }        if ($uri==='/staff/support/tickets' && $this->supportQueue!==null) {
            $installationId = $fields['installation_id'] ?? null;
            $allowedFields = $installationId === null
                ? ['customer_id'] : ['customer_id','installation_id'];
            if (!$this->exactFields($fields,$allowedFields) ||
                !is_string($fields['customer_id']) ||
                !self::uuid($fields['customer_id']) ||
                ($installationId !== null &&
                    (!is_string($installationId) || !self::uuid($installationId)))) {
                throw new RegistrationError('invalid_support_queue_request',422);
            }
            if (!$this->boundary->permitsMutation(
                    $server,$bearer,$csrfHeader,'support.ticket.read',
                    $fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $rows=$this->supportQueue->listForCustomer(
                $bearer,$fields['customer_id'],0,25,$installationId);
            return ['kind'=>'private_support_html',
                'html'=>CentralStaffSupportQueueHtmlRenderer::render($rows)];
        }
        if ($uri==='/staff/audit/staff' && $this->auditHistory!==null) {
            if (!$this->exactFields($fields,['subject_staff_id']) ||
                !is_string($fields['subject_staff_id']) ||
                !self::uuid($fields['subject_staff_id'])) {
                throw new RegistrationError('invalid_staff_audit_request',422);
            }
            if (!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'audit.read',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_audit_html',
                'html'=>$this->auditHistory->render(
                    $bearer,$fields['subject_staff_id'])];
        }
        if ($uri==='/staff/team/accounts' && $this->staffDirectory!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_staff_directory_request',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_staff_directory_html',
                'html'=>CentralStaffAccountDirectory::html(
                    $this->staffDirectory->listStaff($bearer,0,25))];
        }
        if ($uri==='/staff/team/roles' && $this->staffRoles!==null) {
            if (!$this->exactFields($fields,['subject_staff_id']) ||
                !is_string($fields['subject_staff_id']) ||
                !self::uuid($fields['subject_staff_id'])) {
                throw new RegistrationError('invalid_staff_roles_request',422);
            }
            if (!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_staff_roles_html',
                'html'=>CentralStaffRoleGrantDirectory::html(
                    $this->staffRoles->listForStaff(
                        $bearer,$fields['subject_staff_id']))];
        }
        if ($uri==='/staff/licensing/prepare' && $this->licensePreparation!==null) {
            if(!$this->exactFields($fields,
                    ['customer_id','installation_id','invoice_id']) ||
                !is_string($fields['customer_id']??null) ||
                !is_string($fields['installation_id']??null) ||
                !is_string($fields['invoice_id']??null) ||
                !self::uuid($fields['customer_id']) ||
                !self::uuid($fields['installation_id']) ||
                !self::uuid($fields['invoice_id'])) {
                throw new RegistrationError('invalid_license_request',422);
            }
            if(!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                'license.issue_paid',$fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $result=$this->licensePreparation->prepareForCustomer($bearer,
                $fields['customer_id'],$fields['invoice_id'],$fields['installation_id'],
                new \DateTimeImmutable('now'));
            return ['kind'=>'private_license_prepare_html',
                'html'=>CentralStaffLicensePreparationRenderer::receipt($result)];
        }        if ($uri==='/staff/billing/payment-evidence/decide') {
            if(!$this->exactFields($fields,
                    ['customer_id','evidence_id','decision','reason']) ||
                !is_string($fields['customer_id']??null) ||
                !is_string($fields['evidence_id']??null) ||
                !is_string($fields['decision']??null) ||
                !is_string($fields['reason']??null) ||
                !self::uuid($fields['customer_id']) ||
                !self::uuid($fields['evidence_id']) ||
                !in_array($fields['decision'],['reviewed','rejected'],true) ||
                mb_strlen($fields['reason'])<12 || mb_strlen($fields['reason'])>400) {
                throw new RegistrationError('invalid_payment_evidence_review',422);
            }
            $result=$this->billing->decide($server,$bearer,$csrfHeader,
                $fields['customer_id'],$fields['evidence_id'],
                $fields['decision'],$fields['reason']);
            return ['kind'=>'private_billing_review_html',
                'html'=>CentralStaffBillingEvidenceRenderer::receipt($result)];
        }        if ($uri==='/staff/support/reply' && $this->supportReply!==null) {
            if(!$this->exactFields($fields,
                    ['customer_id','ticket_id','message_id','body']) ||
                !is_string($fields['customer_id']) ||
                !is_string($fields['ticket_id']) ||
                !is_string($fields['message_id']) ||
                !is_string($fields['body']) ||
                !self::uuid($fields['customer_id']) ||
                !self::uuid($fields['ticket_id']) ||
                !self::uuid($fields['message_id'])) {
                throw new RegistrationError('invalid_support_reply_request',422);
            }
            if(!$this->boundary->permitsMutation($server,$bearer,$csrfHeader,
                'support.reply',$fields['customer_id'])) {
                throw new RegistrationError('staff_portal_denied');
            }
            $receipt=$this->supportReply->reply(
                $bearer,$fields['customer_id'],$fields['ticket_id'],
                $fields['message_id'],$fields['body']);
            return ['kind'=>'private_support_reply_html',
                'html'=>CentralStaffSessionSupportReply::html($receipt)];
        }
        if ($uri==='/staff/account/password/change' &&
            $this->ownPassword!==null) {
            if(!$this->exactFields($fields,['current_password','new_password']) ||
                !is_string($fields['current_password']) ||
                !is_string($fields['new_password']) ||
                !$this->boundary->permitsOwnAccountMutation(
                    $server,$bearer,$csrfHeader)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $this->ownPassword->change(
                $bearer,$fields['current_password'],$fields['new_password']);
            // Core password change revokes this AND all other staff sessions.
            // Emit the existing strictly host-only cookie clear response.
            return ['kind'=>'internal_logout',
                'clear_cookie_name'=>CentralStaffHttpPolicy::COOKIE_NAME,
                'clear_cookie_options'=>array_replace(
                    CentralStaffHttpPolicy::cookieOptions(time()),['expires'=>1])
            ];
        }
        if ($uri==='/staff/team/dashboard' && $this->teamDashboard!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_staff_dashboard',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_team_dashboard_html',
                'html'=>$this->teamDashboard->render($bearer,$csrfHeader)];
        }
        if ($uri==='/staff/team/activation-review' &&
            $this->activationReview!==null) {
            if (!$this->exactFields($fields,['target_staff_id']) ||
                !is_string($fields['target_staff_id']) ||
                !self::uuid($fields['target_staff_id'])) {
                throw new RegistrationError('invalid_staff_activation_review',422);
            }
            if (!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.create',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $record=$this->activationReview->inspect(
                $bearer,$fields['target_staff_id']);
            return ['kind'=>'private_staff_activation_readiness_html',
                'html'=>CentralStaffActivationReadiness::html($record)];
        }
        if ($uri==='/staff/team/create-pending' &&
            $this->provisioner!==null) {
            if(!$this->exactFields($fields,
                ['email','display_name','reason']) ||
                !is_string($fields['email']) ||
                !is_string($fields['display_name']) ||
                !is_string($fields['reason'])) {
                throw new RegistrationError('invalid_staff_provision_request',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.create',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $record=$this->provisioner->createPending(
                $bearer,$fields['email'],$fields['display_name'],
                $fields['reason']);
            return ['kind'=>'private_staff_provisioned_html',
                'html'=>CentralStaffProvisioningService::html($record)];
        }
        if($uri==='/staff/audit/dashboard' && $this->auditorHome!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_staff_auditor_dashboard',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'audit.read',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_auditor_home_html',
                'html'=>$this->auditorHome->render($bearer,$csrfHeader)];
        }
        if($uri==='/staff/team/role-requests' &&
            $this->roleReviewQueue!==null) {
            if($fields!==[]) {
                throw new RegistrationError('invalid_staff_review_queue',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            return ['kind'=>'private_role_review_html',
                'html'=>CentralStaffRoleReviewQueue::html(
                    $this->roleReviewQueue->listPending($bearer,25),$csrfHeader)];
        }
        if($uri==='/staff/team/role-decisions' &&
            $this->roleDecisions!==null) {
            if(!$this->exactFields($fields,
                    ['request_id','decision_id','outcome','reason']) ||
                !is_string($fields['request_id']) ||
                !is_string($fields['decision_id']) ||
                !is_string($fields['outcome']) ||
                !is_string($fields['reason']) ||
                !self::uuid($fields['request_id']) ||
                !self::uuid($fields['decision_id'])) {
                throw new RegistrationError('invalid_staff_role_decision',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $decision=$this->roleDecisions->decide(
                $bearer,$fields['request_id'],$fields['decision_id'],
                $fields['outcome'],$fields['reason']);
            return ['kind'=>'private_staff_role_decision_html',
                'html'=>CentralStaffRoleDecisionService::html($decision)];
        }
        if($uri==='/staff/team/role-request' &&
            $this->roleRequestWriter!==null) {
            if(!$this->exactFields($fields,[
                'request_id','target_staff_id','role',
                'customer_scope_id','reason']) ||
                !is_string($fields['request_id']) ||
                !is_string($fields['target_staff_id']) ||
                !is_string($fields['role']) ||
                !is_string($fields['customer_scope_id']) ||
                !is_string($fields['reason']) ||
                !self::uuid($fields['request_id']) ||
                !self::uuid($fields['target_staff_id']) ||
                ($fields['customer_scope_id']!=='' &&
                    !self::uuid($fields['customer_scope_id']))) {
                throw new RegistrationError('invalid_staff_role_request',422);
            }
            if(!$this->boundary->permitsMutation(
                $server,$bearer,$csrfHeader,'staff.roles.assign',null)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $result=$this->roleRequestWriter->request(
                $bearer,$fields['request_id'],$fields['target_staff_id'],
                $fields['role'],$fields['customer_scope_id']===''
                    ?null:$fields['customer_scope_id'],$fields['reason']);
            return ['kind'=>'private_role_request_receipt_html',
                'html'=>CentralStaffRoleRequestService::html($result)];
        }
        throw new RegistrationError('staff_route_not_found',404);
    }

    /** @param array<string,mixed> $fields
     *  @param array<int,string> $names
     */
    private function exactFields(array $fields,array $names): bool
    {
        $actual=array_keys($fields);
        sort($actual,SORT_STRING);
        sort($names,SORT_STRING);
        return $actual===$names;
    }

    /**
     * Authenticated GET navigation. Read-only; every resource is re-authorized
     * against the live MFA session and current grants. No query strings.
     * @return array<string,mixed>
     */
    public function dispatchRead(array $server,array $cookies): array
    {
        if (!$this->enabled || !CentralStaffHttpPolicy::staffReadAllowed($server)) {
            throw new RegistrationError('staff_portal_denied');
        }
        $uri=$server['REQUEST_URI']??null;
        if(!is_string($uri) || strlen($uri)>256) {
            throw new RegistrationError('staff_portal_denied');
        }
        $bearer=$cookies[CentralStaffHttpPolicy::COOKIE_NAME]??null;
        if(!is_string($bearer) || preg_match('/^[a-f0-9]{64}$/D',$bearer)!==1) {
            throw new RegistrationError('staff_portal_denied');
        }
        $csrf=$this->csrfTokens?->issue($bearer);
        if(!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D',$csrf)!==1) {
            throw new RegistrationError('staff_portal_denied');
        }
        $path=parse_url($uri,PHP_URL_PATH);
        $content=null;$title=null;$active='home';
        if($path==='/staff' || $path==='/staff/home') {
            if($this->staffHome===null) throw new RegistrationError('staff_portal_denied');
            $title='Control Center';$content=$this->staffHome->render($bearer,$csrf);
        } elseif($path==='/staff/team' && $this->teamDashboard!==null) {
            $title='Staff and permissions';$active='team';
            $content=$this->teamDashboard->render($bearer,$csrf);
        } elseif($path==='/staff/plans' && $this->planCatalog!==null) {
            $rows=$this->planCatalog->recent($bearer,25);
            $title='Subscriptions and plans';$active='plans';
            $content=CentralStaffVendorPlanCatalogRenderer::form($csrf,$rows);
        } elseif($path==='/staff/audit' && $this->auditHistory!==null && $this->sessions!==null) {
            $subject=$this->sessions->staffFor($bearer);
            if(!is_string($subject)) throw new RegistrationError('staff_portal_denied');
            $title='Security and audit';$active='audit';
            $content=$this->auditHistory->render($bearer,$subject);
        } elseif($path==='/staff/staff' && $this->staffDirectory!==null) {
            $rows=$this->staffDirectory->listStaff($bearer,0,25);
            $title='Staff directory';$active='team';
            $content=CentralStaffAccountDirectory::html($rows);
        } elseif($path==='/staff/licenses/expiring') {
            if($this->licenseExpiry===null) throw new RegistrationError('staff_portal_denied');
            $title='License expiry watch';$active='plans';
            $content=CentralStaffLicenseExpiryRenderer::html($this->licenseExpiry->rows($bearer));
        } elseif($path==='/staff/customers/directory') {
            if($this->customerDirectory===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->customerDirectory->search($bearer,'',20);
            $title='Customers and installations';$active='customers';
            $content=CentralStaffCustomerDirectoryRenderer::html($rows,$csrf,'');
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})$#D',$path,$m)===1) {
            if($this->dashboard===null) throw new RegistrationError('staff_portal_denied');
            $title='Customer workspace';$active='customers';
            $content=$this->dashboard->render($bearer,$m[1],$csrf);
            $content.='<p><a href="/staff/customers/'.$m[1].'/licensing">Licensing and renewals</a> · '
                .'<a href="/staff/customers/'.$m[1].'/billing">Customer billing</a> · '
                .'<a href="/staff/customers/'.$m[1].'/support">Support tickets</a> · '
                .'<a href="/staff/customers/'.$m[1].'/installations">Installations</a> · '
                .'<a href="/staff/customers/'.$m[1].'/renewals">Renewal queue</a> · '
                .'<a href="/staff/customers/'.$m[1].'/invoices">Vendor invoices</a> · '
                .'<a href="/staff/customers/'.$m[1].'/payment-evidence">Payment evidence</a></p>';
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/licensing$#D',$path,$m)===1) {
            if($this->licenseDirectory===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->licenseDirectory->listForCustomer($bearer,$m[1],50);
            $title='Customer licensing';$active='customers';
            $canPrepare=$this->licensePreparation!==null
                &&$this->licenseDirectory->canPrepare($bearer,$m[1]);
            $invoices=$canPrepare
                ?$this->licenseDirectory->invoicesForRenewal($bearer,$m[1]) : [];
            $proof=$canPrepare?$csrf:null;
            $content=CentralStaffLicenseDirectoryRenderer::html($rows,$m[1],$proof,$invoices);
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/renewals$#D',$path,$m)===1) {
            if($this->licenseQueue===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->licenseQueue->listPending($bearer,$m[1],0,25);
            $canIssue=$this->licenseDirectory!==null
                &&$this->licenseDirectory->canPrepare($bearer,$m[1]);
            $title='License preparation and renewal';$active='customers';
            $content=CentralStaffLicenseQueueHtmlRenderer::render($rows,$csrf,$canIssue);
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/invoices$#D',$path,$m)===1) {
            if($this->invoiceDirectory===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->invoiceDirectory->listForCustomer($bearer,$m[1],25);
            $title='Vendor invoice directory';$active='customers';
            $content=CentralStaffVendorInvoiceDirectoryRenderer::render($rows,$m[1],$csrf);
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/payment-evidence$#D',$path,$m)===1) {
            $rows=$this->billing->pendingForPage($bearer,$m[1]);
            $title='Payment evidence review';$active='customers';
            $content=CentralStaffBillingEvidenceRenderer::html($rows,$m[1],$csrf);
        } elseif(preg_match('#^/staff/licenses/([0-9a-f-]{36})/designer-credit$#D',$path,$m)===1) {
            if($this->designerCredit===null || $this->licenseDirectory===null) {
                throw new RegistrationError('staff_portal_denied');
            }
            $customer=$this->designerCredit->customerForLicense($m[1]);
            if($customer===null || !$this->licenseDirectory->canPrepare($bearer,$customer)) {
                throw new RegistrationError('staff_portal_denied');
            }
            $title='Designer credit';$active='customers';
            $content=CentralStaffDesignerCreditRenderer::fragment($m[1],$csrf,self::uuidv4(),
                $this->designerCredit->history($bearer,$m[1]));
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/billing$#D',$path,$m)===1) {
            if($this->invoiceDirectory===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->invoiceDirectory->listForCustomer($bearer,$m[1],25);
            $title='Customer billing';$active='customers';
            $content=CentralStaffVendorInvoiceDirectoryRenderer::render($rows,$m[1],$csrf);
            $evidenceRows=$this->billing->pendingForPage($bearer,$m[1]);
            if($evidenceRows!==[]) {
                $content.=CentralStaffBillingEvidenceRenderer::html($evidenceRows,$m[1],$csrf);
            }
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/support$#D',$path,$m)===1) {
            if($this->supportQueue===null) throw new RegistrationError('staff_portal_denied');
            $rows=$this->supportQueue->listForCustomer($bearer,$m[1],0,25);
            $title='Customer support';$active='customers';
            $replyProof=$this->supportQueue->canReply($bearer,$m[1])?$csrf:null;
            $content=CentralStaffSupportQueueHtmlRenderer::render($rows,$m[1],$replyProof);
        } elseif(preg_match('#^/staff/customers/([0-9a-f-]{36})/installations$#D',$path,$m)===1) {
            if($this->installationDirectory===null) throw new RegistrationError('staff_portal_denied');
            $title='Customer installations';$active='customers';
            $content=$this->installationDirectory->render($bearer,$m[1],$csrf);
        } else {
            throw new RegistrationError('staff_page_not_found',404);
        }
        $html=CentralStaffPortalReadPage::render($title,$content,$csrf,$active);
        return ['kind'=>'private_read_html','html'=>$html];
    }
    private static function uuidv4(): string
    {
        $b=random_bytes(16);
        $b[6]=chr((ord($b[6])&15)|64);
        $b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b);

        return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'
            .substr($h,16,4).'-'.substr($h,20);
    }
    private static function uuid(string $id): bool
    {
        return preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
            $id)===1;
    }
}
