<?php

namespace Tests\Unit;

use App\Models\Nursery;
use App\Services\RazorpayGatewayService;
use Tests\TestCase;

class RazorpaySignatureTest extends TestCase
{
    public function test_checkout_signature_verification_validates_hmac_sha256(): void
    {
        $service = new RazorpayGatewayService;
        $nursery = new Nursery;
        $nursery->razorpay_key_secret = 'test_secret_key';

        $valid = hash_hmac('sha256', 'order_123|pay_456', 'test_secret_key');

        $this->assertTrue($service->verifyCheckoutSignature($nursery, 'order_123', 'pay_456', $valid));
        $this->assertFalse($service->verifyCheckoutSignature($nursery, 'order_123', 'pay_456', 'tampered'));
    }

    public function test_webhook_signature_verification_requires_matching_secret(): void
    {
        $service = new RazorpayGatewayService;
        $nursery = new Nursery;
        $nursery->razorpay_webhook_secret = 'whsec_test_999';

        $rawBody = '{"event":"payment.captured"}';
        $valid = hash_hmac('sha256', $rawBody, 'whsec_test_999');

        $this->assertTrue($service->verifyWebhookSignature($nursery, $rawBody, $valid));
        $this->assertFalse($service->verifyWebhookSignature($nursery, $rawBody, 'bad_signature'));
    }
}
