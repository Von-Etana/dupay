<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ForeignAccountRequest;
use Illuminate\Support\Facades\Session;
use App\TraitsFolder\MailTrait;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\BridgeClient;
use App\Models\ForeignAccount;

class ForeignAccountRequestController extends Controller
{
    use MailTrait;
    
    public function index()
    {
        $data["page_title"] = "Foreign Account";
        $data["page_sub_title"] = "View All Request";
        $data["breadcrumb"] = [
            [
                "title" => "Home",
                "url" => route('admin.index')
            ],
            [
                "title" => $data["page_sub_title"],
                "url" => null
            ],
        ];
        
        $currency = strtoupper((string) request()->query('currency', ''));
        if (!in_array($currency, ['', 'USD', 'EUR', 'GBP'], true)) {
            $currency = '';
        }
        $requests = ForeignAccountRequest::with('user.profile')
            ->when($currency !== '', function ($query) use ($currency) {
                if ($currency === 'GBP') {
                    $query->whereIn('currency', ['GBP', 'GPB']);
                } else {
                    $query->where('currency', $currency);
                }
            })
            ->latest()->paginate(20)->withQueryString();

        return view('admin.foreign-accounts.index', compact('requests', 'currency') + $data);
    }

    public function show($id)
    {
        $data["page_title"] = "Foreign Account";
        $data["page_sub_title"] = "View Account Request";
        $data["breadcrumb"] = [
            [
                "title" => "Home",
                "url" => route('admin.index')
            ],
            [
                "title" => $data["page_sub_title"],
                "url" => null
            ],
        ];
        
        $request = ForeignAccountRequest::with('user')->findOrFail($id);

        return view('admin.foreign-accounts.show', compact('request') + $data);
    }

    public function edit($id)
    {
        $data["page_title"] = "Foreign Account";
        $data["page_sub_title"] = "View Account Request";
        $data["breadcrumb"] = [
            [
                "title" => "Home",
                "url" => route('admin.index')
            ],
            [
                "title" => $data["page_sub_title"],
                "url" => null
            ],
        ];
        
        $requestData = ForeignAccountRequest::findOrFail($id);

        return view('admin.foreign-accounts.edit', compact('requestData') + $data);
    }

    public function update(Request $request, $id)
    {
        $requestData = ForeignAccountRequest::findOrFail($id);
    
        $data = $request->all();
        
        if ($request->hasFile('document')) {
            $data['document'] = $request->file('document')->store('foreign_accounts/documents', 'public');
        }
    
        if ($request->hasFile('document2')) {
            $data['document2'] = $request->file('document2')->store('foreign_accounts/documents2', 'public');
        }
    
        $requestData->update($data);
    
        session()->flash('message', 'Request updated successfully.');
        session()->flash('type', 'success');
        session()->flash('title', 'Success');
    
        return redirect()->back();
    }

    public function approve($id)
    {
        $requestData = ForeignAccountRequest::findOrFail($id);

        if (config('services.bridge.enabled') && BridgeClient::isSupportedCurrency((string) $requestData->currency)) {
            return $this->issueBridgeAccount($requestData);
        }
    
        if ($requestData->status !== 'pending') {
            return $this->errorRedirect('This request has already been processed.');
        }
    
        if (!$requestData->user) {
            return $this->errorRedirect('User not found.');
        }
    
        $user = $requestData->user;
        
        if (!$user->hasVerifyWallet) {
            return $this->errorRedirect('Kindly verify your account.');
        }
    
        DB::beginTransaction();
    
        try {
            $response = CreateGraphPerson($user, $requestData);
    
            if ($response['status']) {
    
                $return = CreateGraphBankAccount($user, $requestData->currency);
    
                if ($return['status']) {
    
                    $requestData->update([
                        // Graph returns 201 while issuance is still pending.
                        // Do not expose incomplete bank details as an active account.
                        'status'         => !empty($return['pending']) ? 'pending' : 'approved',
                        'decline_reason' => null,
                        'account_id'     => $return['data']['id'] ?? null,
                        'account_number' => $return['data']['account_number'] ?? $return['data']['accountNumber'] ?? null,
                        'bank_name'      => $return['data']['bank_name'] ?? $return['data']['bankName'] ?? null,
                    ]);
    
                    DB::commit();
    
                    return $this->successRedirect(
                        !empty($return['pending'])
                            ? 'Graph accepted the request. Account issuance is pending confirmation.'
                            : 'Request approved and virtual account created successfully on Graph.'
                    );
    
                } else {
                    DB::rollBack();
    
                    return $this->errorRedirect(
                        'Graph Create Bank API error: ' . ($return['message'] ?? 'Unknown error.')
                    );
                }
    
            } else {
                DB::rollBack();
    
                return $this->errorRedirect(
                    'Graph Create Person API error: ' . ($response['message'] ?? 'Unknown error.')
                );
            }
    
        } catch (\Exception $e) {
            DB::rollBack();
    
            return $this->errorRedirect(
                'Unexpected error: ' . $e->getMessage()
            );
        }
    }
    
    public function createBankAccount($id)
    {
        $requestData = ForeignAccountRequest::findOrFail($id);

        if (config('services.bridge.enabled') && BridgeClient::isSupportedCurrency((string) $requestData->currency)) {
            return $this->issueBridgeAccount($requestData);
        }
    
        if ($requestData->status !== 'pending') {
            return $this->errorRedirect('This request has already been processed.');
        }
    
        if (!$requestData->user) {
            return $this->errorRedirect('User not found.');
        }
    
        $user = $requestData->user;
        
        if (!$user->hasVerifyWallet) {
            return $this->errorRedirect('Kindly verify your account.');
        }
    
        DB::beginTransaction();
    
        try {
            $return = CreateGraphBankAccount($user, $requestData->currency);

            if ($return['status']) {

                $requestData->update([
                    'status'         => !empty($return['pending']) ? 'pending' : 'approved',
                    'decline_reason' => null,
                    'account_id'     => $return['data']['id'] ?? null,
                    'account_number' => $return['data']['account_number'] ?? $return['data']['accountNumber'] ?? null,
                    'bank_name'      => $return['data']['bank_name'] ?? $return['data']['bankName'] ?? null,
                ]);

                DB::commit();

                return $this->successRedirect(
                    !empty($return['pending'])
                        ? 'Graph accepted the request. Account issuance is pending confirmation.'
                        : 'Request approved and virtual account created successfully on Graph.'
                );

            } else {
                DB::rollBack();

                return $this->errorRedirect(
                    'Graph Create Bank API error: ' . ($return['message'] ?? 'Unknown error.')
                );
            }

        } catch (\Exception $e) {
            DB::rollBack();
    
            return $this->errorRedirect(
                'Unexpected error: ' . $e->getMessage()
            );
        }
    }

    private function issueBridgeAccount(ForeignAccountRequest $accountRequest)
    {
        if ($accountRequest->status !== 'pending') {
            return $this->errorRedirect('This request has already been processed.');
        }
        if (!$accountRequest->user || !$accountRequest->user->hasVerifyWallet) {
            return $this->errorRedirect('Wallet verification is required.');
        }
        if (!$accountRequest->bridge_customer_id) {
            return $this->errorRedirect('The customer must complete Bridge terms and KYC before account creation.');
        }

        $currency = BridgeClient::normalizeCurrency((string) $accountRequest->currency);
        try {
            $bridge = app(BridgeClient::class);
            $customer = $bridge->customer($accountRequest->bridge_customer_id);
            $accountRequest->update(['bridge_customer_status' => $customer['status'] ?? 'unknown']);
            if (!BridgeClient::canIssueAccount($customer, $currency)) {
                return $this->errorRedirect("Bridge customer KYC or {$currency} account endorsement is not approved yet.");
            }

            // A retry must reconcile an existing account before attempting issuance again.
            if ($accountRequest->account_id) {
                $account = $bridge->virtualAccount($accountRequest->bridge_customer_id, $accountRequest->account_id);
            } else {
                $accounts = $bridge->virtualAccounts($accountRequest->bridge_customer_id);
                $items = $accounts['data'] ?? $accounts;
                $account = null;
                if (is_array($items)) {
                    foreach ($items as $item) {
                        if (is_array($item) && strtolower((string) ($item['source_deposit_instructions']['currency'] ?? '')) === strtolower($currency)) {
                            $account = $item;
                            break;
                        }
                    }
                }
                if (!$account) {
                    $account = $bridge->createVirtualAccount(
                        $accountRequest->bridge_customer_id,
                        $currency,
                        'dupay-foreign-account-' . $accountRequest->id
                    );
                }
            }

            if (empty($account['id']) || ($account['customer_id'] ?? null) !== $accountRequest->bridge_customer_id) {
                return $this->errorRedirect('Bridge returned an account that could not be matched to this customer.');
            }

            $normalized = BridgeClient::normalizeDepositInstructions($account);
            $activated = $normalized['activated'];

            $accountRequest->update([
                'account_id' => $account['id'],
                'account_number' => $normalized['account_number'],
                'bank_name' => $normalized['bank_name'],
                'bridge_bank_routing_number' => $normalized['routing_number'],
                'status' => $activated ? 'approved' : 'pending',
                'decline_reason' => null,
            ]);

            if ($activated) {
                $foreignAccount = ForeignAccount::where('user_id', $accountRequest->user_id)
                    ->whereRaw('UPPER(currency) = ?', [$currency])
                    ->whereIn('status', ['pending', 'active'])
                    ->latest('id')
                    ->first();

                $faData = [
                    'user_id' => $accountRequest->user_id,
                    'account_id' => $account['id'],
                    'holder_id' => $accountRequest->bridge_customer_id,
                    'account_number' => $normalized['account_number'],
                    'account_name' => $normalized['account_name'],
                    'bank_name' => $normalized['bank_name'],
                    'bank_code' => $normalized['bank_code'],
                    'routing_number' => $normalized['routing_number'],
                    'swift_code' => $normalized['swift_code'],
                    'iban' => $normalized['iban'],
                    'bank_address' => $normalized['bank_address'],
                    'currency' => $currency,
                    'status' => 'active',
                    'bank_data' => json_encode($account),
                ];

                if ($foreignAccount) {
                    $foreignAccount->update($faData);
                } else {
                    ForeignAccount::create($faData);
                }
            }

            return $this->successRedirect($activated
                ? "Bridge {$currency} account is active. Bank instructions have been saved."
                : "Bridge accepted the {$currency} request. Account issuance is pending confirmation.");
        } catch (\Throwable $error) {
            \Log::error('Bridge account issuance failed', [
                'request_id' => $accountRequest->id,
                'currency' => $currency,
                'error' => $error->getMessage(),
            ]);
            if ((int) $error->getCode() === 404 && str_starts_with($error->getMessage(), 'Bridge customer lookup failed')) {
                return $this->errorRedirect('Bridge cannot find this customer ID. Check the Bridge account and environment before creating an account.');
            }
            return $this->errorRedirect('Bridge account issuance could not be confirmed. Please retry later.');
        }
    }

    public function updateBridgeStatus(\Illuminate\Http\Request $request, $id)
    {
        $request->validate(['action' => 'required|in:deactivate,reactivate']);
        $accountRequest = ForeignAccountRequest::findOrFail($id);
        if (!$accountRequest->bridge_customer_id || !$accountRequest->account_id) {
            return $this->errorRedirect('This request has no Bridge virtual account.');
        }
        $active = $request->input('action') === 'reactivate';
        try {
            $bridge = app(BridgeClient::class);
            $current = $bridge->virtualAccount($accountRequest->bridge_customer_id, $accountRequest->account_id);
            if (($current['customer_id'] ?? null) !== $accountRequest->bridge_customer_id || ($current['id'] ?? null) !== $accountRequest->account_id) {
                return $this->errorRedirect('Bridge account ownership could not be confirmed.');
            }
            $expected = $active ? 'activated' : 'deactivated';
            if (($current['status'] ?? null) !== $expected) {
                $updated = $bridge->setVirtualAccountActive(
                    $accountRequest->bridge_customer_id,
                    $accountRequest->account_id,
                    $active,
                    'dupay-bridge-status-' . $accountRequest->id . '-' . $request->input('action') . '-' . \Illuminate\Support\Str::uuid()
                );
                if (($updated['status'] ?? null) !== $expected || ($updated['id'] ?? null) !== $accountRequest->account_id) {
                    return $this->errorRedirect('Bridge did not confirm the account status change.');
                }
            }
            ForeignAccount::where('user_id', $accountRequest->user_id)
                ->where('account_id', $accountRequest->account_id)
                ->update(['status' => $active ? 'active' : 'deactivated']);
            \Log::notice('Admin changed Bridge virtual account status', [
                'admin_id' => auth()->id(), 'request_id' => $accountRequest->id,
                'account_id' => $accountRequest->account_id, 'action' => $request->input('action'),
                'ip' => $request->ip(), 'correlation_id' => $request->header('X-Request-ID'),
            ]);
            return $this->successRedirect('Bridge virtual account ' . $expected . '.');
        } catch (\Throwable $error) {
            \Log::error('Bridge virtual account status change failed', ['request_id' => $accountRequest->id, 'error' => $error->getMessage()]);
            return $this->errorRedirect('Bridge could not confirm the status change. Please try again.');
        }
    }
    
    private function successRedirect($message)
    {
        session()->flash('message', $message);
        session()->flash('type', 'success');
        session()->flash('title', 'Success');
        return redirect()->back();
    }
    
    private function errorRedirect($message)
    {
        session()->flash('message', $message);
        session()->flash('type', 'error');
        session()->flash('title', 'Error');
        return redirect()->back();
    }

    public function decline(Request $request, $id)
    {
        $data = $request->all();
        
        $validatedData = Validator::make($data, [
            'reason' => 'required|string|max:1000',
        ]);
        
        if ($validatedData->fails()) {
            $error = implode(', ', $validatedData->errors()->all());
            session()->flash('message', $error);
            Session::flash('type', 'error');
            Session::flash('title', 'Error');
        }
    
        $requestData = ForeignAccountRequest::findOrFail($id);
    
        $requestData->update([
            'status' => 'declined',
            'reason' => $request->reason,
        ]);
    
        $user = $requestData->user;
    
        if ($user && getSiteSettings("email_notify") == "Yes") {
            $message = "Hello {$user->profile->username},\n\n".
                       "We regret to inform you that your request for a foreign account has been declined.\n\n".
                       "Reason for decline: {$request->reason}\n\n".
                       "If you believe this was a mistake or would like to provide more information, ".
                       "please contact our support team.\n\n".
                       "Best regards,\n".
                       config('app.name') . " Team";
    
            $this->sendMail($user->email, $user->profile->first_name ?? "", "Foreign Account Request Details Declined", $message);
        }
    
        session()->flash('message', 'Request declined successfully.');
        Session::flash('type', 'success');
        Session::flash('title', 'Success');
    
        return redirect()->back();
    }


    public function destroy($id)
    {
        $requestData = ForeignAccountRequest::findOrFail($id);
        $requestData->delete();
        
        session()->flash('message', 'Request deleted successfully.');
        Session::flash('type', 'success');
        Session::flash('title', 'Success');

        return redirect()->back();
    }
}
