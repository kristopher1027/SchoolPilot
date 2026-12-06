<?php

namespace Tests\Feature;

use Tests\TestCase;

class TransportIncidentMaintenanceIntegrityTest extends TestCase
{
    public function test_incident_status_transition_is_locked_and_transactional_with_tenant_audit(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/TransportController.php'));
        $method = substr($source, strpos($source, 'public function updateIncident'), strpos($source, 'public function storeMaintenance') - strpos($source, 'public function updateIncident'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $method);
        $this->assertStringContainsString("->where('id', \$incident)->lockForUpdate()->first()", $method);
        $this->assertStringContainsString("->table('transport_incidents')->where('id', \$incident)->update(", $method);
        $this->assertStringContainsString("\$this->audit('transport.incident.updated'", $method);
    }

    public function test_vehicle_maintenance_and_vehicle_status_change_are_atomic_and_locked(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/TransportController.php'));
        $method = substr($source, strpos($source, 'public function storeMaintenance'), strpos($source, 'private function audit') - strpos($source, 'public function storeMaintenance'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $method);
        $this->assertStringContainsString("->table('transport_vehicles')->where('id', \$data['vehicle_id'])->lockForUpdate()->first()", $method);
        $this->assertStringContainsString("->table('transport_vehicle_maintenance')->insertGetId(", $method);
        $this->assertStringContainsString("->table('transport_vehicles')->where('id', \$vehicle->id)->update(", $method);
        $this->assertStringContainsString("\$this->audit('transport.vehicle.maintenance_recorded'", $method);
    }
}
