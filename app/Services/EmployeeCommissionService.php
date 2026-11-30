<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CommissionPayout;
use App\Models\Employee;
use Carbon\Carbon;

class EmployeeCommissionService
{
    /** Commission rate as a percentage (0–100). */
    public function commissionRate(Employee $employee): float
    {
        return (float) ($employee->commission_rate ?? 0);
    }

    /** Commission earned on a single service given its price. */
    public function commissionForService(Employee $employee, float $servicePrice): float
    {
        return round($this->commissionRate($employee) / 100 * $servicePrice, 2);
    }

    /** Base query: completed appointments served by this employee. */
    protected function completedAppointments(Employee $employee, ?Carbon $start = null, ?Carbon $end = null)
    {
        return Appointment::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->where('status', AppointmentStatus::Completed->value)
            ->when($start && $end, fn ($q) => $q->whereBetween('updated_at', [$start, $end]))
            ->with(['service', 'vehicle']);
    }

    /** Accurate price of a single appointment's service (accounts for vehicle-type pricing). */
    protected function appointmentServicePrice(Appointment $appointment): float
    {
        if (! $appointment->service) {
            return 0.0;
        }

        return round($appointment->service->priceForVehicleType($appointment->vehicle?->vehicle_type), 2);
    }

    /**
     * Total commission earned on completed appointments in a period.
     * Commission = commission_rate / 100 * service price, accurate to 2dp.
     * Realistic: accrues when the employee completes a paid service appointment.
     */
    public function earned(Employee $employee, ?Carbon $start = null, ?Carbon $end = null): float
    {
        $rate = $this->commissionRate($employee);

        $revenue = $this->completedAppointments($employee, $start, $end)
            ->get()
            ->sum(fn (Appointment $appointment) => $this->appointmentServicePrice($appointment));

        return round($rate / 100 * $revenue, 2);
    }

    /**
     * Per-service commission breakdown on completed appointments in a period.
     * Each entry: service name, price, commission. Accurate to 2dp.
     */
    public function serviceCommissions(Employee $employee, ?Carbon $start = null, ?Carbon $end = null): array
    {
        $rate = $this->commissionRate($employee);

        return $this->completedAppointments($employee, $start, $end)
            ->get()
            ->map(function (Appointment $appointment) use ($rate) {
                $price = $this->appointmentServicePrice($appointment);

                return [
                    'service' => $appointment->service?->name ?? 'Service',
                    'price' => $price,
                    'quantity' => 1,
                    'revenue' => $price,
                    'commission' => round($rate / 100 * $price, 2),
                ];
            })
            ->all();
    }

    /** Total commission already paid out to an employee. */
    public function paid(Employee $employee, ?Carbon $start = null, ?Carbon $end = null): float
    {
        $query = CommissionPayout::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->when($start && $end, fn ($q) => $q->whereBetween('paid_at', [$start, $end]));

        return round((float) $query->sum('amount'), 2);
    }

    /** Unpaid commission balance (earned minus paid out, all time). Resets to 0 after Mark as Paid. */
    public function unpaidTotal(Employee $employee): float
    {
        return max(0, round($this->earned($employee) - $this->paid($employee), 2));
    }

    /** Commission earned today. */
    public function today(Employee $employee): float
    {
        return $this->earned($employee, now()->startOfDay(), now()->endOfDay());
    }

    /** Commission earned this week. */
    public function thisWeek(Employee $employee): float
    {
        return $this->earned($employee, now()->startOfWeek(), now()->endOfWeek());
    }

    /** Commission earned this month. */
    public function thisMonth(Employee $employee): float
    {
        return $this->earned($employee, now()->startOfMonth(), now()->endOfMonth());
    }
}
