<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\JobAssignedToEmployee;
use Tests\TestCase;

class JobAssignmentNotificationTest extends TestCase
{
    public function test_appointment_assignment_links_to_the_employee_appointment_page(): void
    {
        $notification = new JobAssignedToEmployee(
            jobType: 'appointment',
            jobId: 42,
            jobNumber: 'APT-42',
            scheduledAt: 'Nov 29, 1:00 PM',
            serviceName: 'Wheel Alignment',
        );

        $this->assertSame(
            '/employee/appointments/42',
            $notification->toArray(new User)['url'],
        );
    }

    public function test_roadside_assignment_links_to_the_employee_roadside_page(): void
    {
        $notification = new JobAssignedToEmployee(
            jobType: 'roadside',
            jobId: 7,
            jobNumber: 'RS-7',
            scheduledAt: 'ASAP',
            location: '123 Main St',
            urgency: 'urgent',
        );

        $this->assertSame(
            '/employee/roadside/7',
            $notification->toArray(new User)['url'],
        );
    }
}
