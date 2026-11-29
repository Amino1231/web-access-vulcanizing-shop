<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Order;
use App\Models\RoadSideRequest;
use App\Models\User;
use App\Notifications\AppointmentBooked;
use App\Notifications\JobAcceptedByEmployee;
use App\Notifications\JobCancelledByEmployee;
use App\Notifications\JobCompletedByEmployee;
use App\Notifications\OrderCancelledByCustomer;
use App\Notifications\OrderPlaced;
use App\Notifications\OrderStatusChanged;
use App\Notifications\RoadsideRequested;
use App\Notifications\RoadsideStatusChanged;
use Tests\TestCase;

class NotificationDestinationTest extends TestCase
{
    public function test_appointment_booked_links_to_the_owner_appointment_card(): void
    {
        $appointment = new Appointment;
        $appointment->id = 42;
        $appointment->appointment_number = 'APT-42';
        $appointment->setRelation('customer', null);

        $this->assertSame(
            '/owner/appointments?search=APT-42&statusFilter=all#appointment-42',
            (new AppointmentBooked($appointment))->toDatabase(new User)['url'],
        );
    }

    public function test_roadside_requested_links_to_the_owner_roadside_card(): void
    {
        $request = new RoadSideRequest;
        $request->id = 7;
        $request->request_number = 'RS-7';
        $request->setRelation('customer', null);

        $this->assertSame(
            '/owner/roadside?search=RS-7&statusFilter=all#roadside-7',
            (new RoadsideRequested($request))->toDatabase(new User)['url'],
        );
    }

    public function test_roadside_status_changed_opens_the_request_on_the_customer_map(): void
    {
        $request = new RoadSideRequest;
        $request->id = 7;
        $request->request_number = 'RS-7';

        $this->assertSame(
            '/customer/map?request=7',
            (new RoadsideStatusChanged($request, 'accepted'))->toDatabase(new User)['url'],
        );
    }

    public function test_order_placed_links_to_the_owner_order_card(): void
    {
        $order = $this->order();

        $this->assertSame(
            '/owner/order_management?search=ORD-9&statusFilter=all#order-9',
            (new OrderPlaced($order))->toDatabase(new User)['url'],
        );
    }

    public function test_order_cancelled_by_customer_links_to_the_owner_order_card(): void
    {
        $order = $this->order();

        $this->assertSame(
            '/owner/order_management?search=ORD-9&statusFilter=all#order-9',
            (new OrderCancelledByCustomer($order))->toDatabase(new User)['url'],
        );
    }

    public function test_order_status_changed_opens_the_order_for_the_customer(): void
    {
        $order = $this->order();

        $this->assertSame(
            '/customer/orders?order=9',
            (new OrderStatusChanged($order, 'processing'))->toDatabase(new User)['url'],
        );
    }

    public function test_employee_job_updates_link_to_the_matching_owner_card(): void
    {
        $this->assertSame(
            '/owner/appointments?search=APT-42&statusFilter=all#appointment-42',
            (new JobAcceptedByEmployee('appointment', 42, 'APT-42', 'Juan'))->toArray(new User)['url'],
        );

        $this->assertSame(
            '/owner/roadside?search=RS-7&statusFilter=all#roadside-7',
            (new JobCompletedByEmployee('roadside', 7, 'RS-7', 'Juan'))->toArray(new User)['url'],
        );

        $this->assertSame(
            '/owner/appointments?search=APT-42&statusFilter=all#appointment-42',
            (new JobCancelledByEmployee('appointment', 42, 'APT-42', 'Juan'))->toArray(new User)['url'],
        );
    }

    private function order(): Order
    {
        $order = new Order;
        $order->id = 9;
        $order->order_number = 'ORD-9';
        $order->total = 100;
        $order->setRelation('customer', null);

        return $order;
    }
}
