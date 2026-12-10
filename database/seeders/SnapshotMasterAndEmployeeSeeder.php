<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkArea;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SnapshotMasterAndEmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $organizations = array (
  0 => 
  array (
    'code' => 'PGN',
    'name' => 'PT. Perusahaan Gas Negara (Persero) Tbk.',
  ),
  1 => 
  array (
    'code' => 'PKJ',
    'name' => 'PT Permata Karya Jasa',
  ),
);

        $departments = array (
  0 => 
  array (
    'code' => 'MESI',
    'name' => 'Management Enterprise System Infrastructure Information (MESI)',
    'organization_code' => 'PGN',
  ),
);

        $positions = array (
  0 => 
  array (
    'code' => 'DIV-AIMS',
    'name' => 'Division Head Asset Integrity Management System',
    'level' => 0,
  ),
  1 => 
  array (
    'code' => 'AS-GSOR',
    'name' => 'Assistant, Gas System Operation Region III (Network Operator)',
    'level' => 1,
  ),
  2 => 
  array (
    'code' => 'BDH-PKJ',
    'name' => 'Business Division Head',
    'level' => 1,
  ),
  3 => 
  array (
    'code' => 'MGR',
    'name' => 'Manager',
    'level' => 1,
  ),
  4 => 
  array (
    'code' => 'SR-EXP-GTOST',
    'name' => 'Sr. Expert I, Gas Transmission Operation System and Technology',
    'level' => 1,
  ),
  5 => 
  array (
    'code' => 'SR-EXP-IIS',
    'name' => 'Sr. Expert I. Infrastructure Information System',
    'level' => 1,
  ),
  6 => 
  array (
    'code' => 'SPV',
    'name' => 'Supervisor',
    'level' => 2,
  ),
  7 => 
  array (
    'code' => 'ADM-NO',
    'name' => 'Admin Network Operator',
    'level' => 3,
  ),
  8 => 
  array (
    'code' => 'HR-ADM',
    'name' => 'HR/Admin',
    'level' => 3,
  ),
  9 => 
  array (
    'code' => 'STF',
    'name' => 'Staff',
    'level' => 3,
  ),
  10 => 
  array (
    'code' => 'DNS-QA-R1',
    'name' => 'Data Non Spatial Quality Assurance Regional 1',
    'level' => 4,
  ),
  11 => 
  array (
    'code' => 'DNS-QA-R2',
    'name' => 'Data Non Spatial Quality Assurance Regional 2',
    'level' => 4,
  ),
  12 => 
  array (
    'code' => 'DNS-QA-R3',
    'name' => 'Data Non Spatial Quality Assurance Regional 3',
    'level' => 4,
  ),
  13 => 
  array (
    'code' => 'DRV',
    'name' => 'Driver',
    'level' => 4,
  ),
  14 => 
  array (
    'code' => 'DS-QA-R1',
    'name' => 'Data Spatial Quality Assurance SSWJ AOSS - Regional 1',
    'level' => 4,
  ),
  15 => 
  array (
    'code' => 'DS-QA-R2',
    'name' => 'Data Spatial Quality Assurance SSWJ AOL - Regional 2',
    'level' => 4,
  ),
  16 => 
  array (
    'code' => 'DS-QA-R3',
    'name' => 'Data Spatial Quality Assurance SSWJ AOJBB - Regional 3',
    'level' => 4,
  ),
  17 => 
  array (
    'code' => 'DS-QA-SHG',
    'name' => 'Data Spatial Quality Assurance SHG',
    'level' => 4,
  ),
  18 => 
  array (
    'code' => 'MGR-KTR',
    'name' => 'Manajer Kontrak',
    'level' => 4,
  ),
  19 => 
  array (
    'code' => 'NO',
    'name' => 'Network Operator',
    'level' => 4,
  ),
  20 => 
  array (
    'code' => 'OBD-ABD',
    'name' => 'Operator Basis Data Asbuilt Drawing',
    'level' => 4,
  ),
  21 => 
  array (
    'code' => 'OBD-NS-R1',
    'name' => 'Operator Basis Data Non Spatial Regional 1',
    'level' => 4,
  ),
  22 => 
  array (
    'code' => 'OBD-NS-R2',
    'name' => 'Operator Basis Data Non Spatial Regional 2',
    'level' => 4,
  ),
  23 => 
  array (
    'code' => 'OBD-NS-R3',
    'name' => 'Operator Basis Data Non Spatial Regional 3',
    'level' => 4,
  ),
  24 => 
  array (
    'code' => 'OBD-S-R1',
    'name' => 'Operator Basis Data Spatial Regional 1',
    'level' => 4,
  ),
  25 => 
  array (
    'code' => 'OBD-S-R2',
    'name' => 'Operator Basis Data Spatial Regional 2',
    'level' => 4,
  ),
  26 => 
  array (
    'code' => 'OBD-S-R3',
    'name' => 'Operator Basis Data Spatial Regional 3',
    'level' => 4,
  ),
  27 => 
  array (
    'code' => 'ODT-DIG',
    'name' => 'Operator Dokumen Teknis Digital',
    'level' => 4,
  ),
  28 => 
  array (
    'code' => 'ODT-SHG',
    'name' => 'Operator Dokumen Teknis SHG',
    'level' => 4,
  ),
  29 => 
  array (
    'code' => 'PRG-AIM',
    'name' => 'Programmer - AIMS MIRACLE',
    'level' => 4,
  ),
  30 => 
  array (
    'code' => 'PRG-BI-SHG',
    'name' => 'Programmer - BI Dashboard SHG',
    'level' => 4,
  ),
  31 => 
  array (
    'code' => 'PRG-BI-SHP',
    'name' => 'Programmer - BI Dasboard SH Pertamina',
    'level' => 4,
  ),
  32 => 
  array (
    'code' => 'PRG-MCP',
    'name' => 'Programmer - MOC, CR7, PSSR',
    'level' => 4,
  ),
  33 => 
  array (
    'code' => 'PRG-NPO',
    'name' => 'Programmer - NICO, PICO',
    'level' => 4,
  ),
  34 => 
  array (
    'code' => 'SA-ALL',
    'name' => 'System Analyst -All System',
    'level' => 4,
  ),
  35 => 
  array (
    'code' => 'SAP-PGN',
    'name' => 'SAP PM Operator PGN',
    'level' => 4,
  ),
  36 => 
  array (
    'code' => 'SAP-SHG',
    'name' => 'SAP PM Operator SHG',
    'level' => 4,
  ),
  37 => 
  array (
    'code' => 'SEK-KTR',
    'name' => 'Sekretaris Kontrak',
    'level' => 4,
  ),
  38 => 
  array (
    'code' => 'SR-EXP-GSOR-1',
    'name' => 'Sr. Expert I, Gas System Operation Region I',
    'level' => 4,
  ),
);

        $workAreas = array (
  0 => 
  array (
    'code' => 'BIT',
    'name' => 'Bitung',
    'department_code' => 'MESI',
    'coordinator_nip' => 'PGN-002',
  ),
  1 => 
  array (
    'code' => 'BJN',
    'name' => 'Bojonegara',
    'department_code' => 'MESI',
    'coordinator_nip' => 'NO-20001',
  ),
  2 => 
  array (
    'code' => 'JKT',
    'name' => 'Jakarta',
    'department_code' => 'MESI',
    'coordinator_nip' => 'PGN-002',
  ),
  3 => 
  array (
    'code' => 'MES',
    'name' => 'Medan',
    'department_code' => 'MESI',
    'coordinator_nip' => 'PGN-005',
  ),
  4 => 
  array (
    'code' => 'SUB',
    'name' => 'Surabaya',
    'department_code' => 'MESI',
    'coordinator_nip' => '19150787',
  ),
);

        $employees = array (
  0 => 
  array (
    'identity_number' => '125920052',
    'name' => 'Agung Nugraha',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DS-QA-SHG',
    'manager_nip' => 'PGN-004',
    'username' => 'agung.nugraha',
    'email' => 'agung.nugraha@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  1 => 
  array (
    'identity_number' => '125890278',
    'name' => 'Agus Arifin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'agus.arifin',
    'email' => 'agus.arifin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  2 => 
  array (
    'identity_number' => 'SUPERADMIN-2',
    'name' => 'Ahmad Kafin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'STF',
    'manager_nip' => NULL,
    'username' => 'ahmad.kafin-e',
    'email' => 'ahmad.kafin@motiva.local',
    'roles' => 
    array (
      0 => 'Superadmin',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  3 => 
  array (
    'identity_number' => '126020033',
    'name' => 'Akbar Maulana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'akbar.maulana',
    'email' => 'akbar.maulana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  4 => 
  array (
    'identity_number' => '126000024',
    'name' => 'Alfian Akbar Maulana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'ODT-SHG',
    'manager_nip' => 'PGN-004',
    'username' => 'alfian.maulana',
    'email' => 'alfian.maulana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  5 => 
  array (
    'identity_number' => '125010128',
    'name' => 'Andika Bagus Pambudi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'PRG-AIM',
    'manager_nip' => 'PGN-003',
    'username' => 'andika.pambudi',
    'email' => 'andika.pambudi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  6 => 
  array (
    'identity_number' => '125910273',
    'name' => 'Andriansyah Ginting',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'NO',
    'manager_nip' => 'PGN-005',
    'username' => 'andriansyah.ginting',
    'email' => 'andriansyah.ginting@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  7 => 
  array (
    'identity_number' => '125910272',
    'name' => 'Anggi Gustianto',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'anggi.gustianto',
    'email' => 'anggi.gustianto@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  8 => 
  array (
    'identity_number' => '125900276',
    'name' => 'Anggit Kurniawan',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'anggit.kurniawan',
    'email' => 'anggit.kurniawan@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  9 => 
  array (
    'identity_number' => '125920054',
    'name' => 'Arie Masyaid Lubis',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-NS-R1',
    'manager_nip' => 'PGN-004',
    'username' => 'arie.lubis',
    'email' => 'arie.lubis@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  10 => 
  array (
    'identity_number' => '125940055',
    'name' => 'Aris Dwi Yunanto',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DNS-QA-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'aris.yunanto',
    'email' => 'aris.yunanto@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  11 => 
  array (
    'identity_number' => '126980030',
    'name' => 'Artdiena Izdihar Darin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'artdiena.darin',
    'email' => 'artdiena.darin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  12 => 
  array (
    'identity_number' => '125820288',
    'name' => 'Asep Muhtar Maulana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'asep.maulana',
    'email' => 'asep.maulana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  13 => 
  array (
    'identity_number' => '125870295',
    'name' => 'Asep Najiulloh',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'DRV',
    'manager_nip' => 'NO-20001',
    'username' => 'asep.najiulloh',
    'email' => 'asep.najiulloh@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  14 => 
  array (
    'identity_number' => '126000027',
    'name' => 'Aulia Rahma Adissa',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'ADM-NO',
    'manager_nip' => NULL,
    'username' => 'aulia.adissa',
    'email' => 'aulia.adissa@motiva.local',
    'roles' => 
    array (
      0 => 'HR',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  15 => 
  array (
    'identity_number' => '126020049',
    'name' => 'Ayodya Asa Rizdinda',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'ADM-NO',
    'manager_nip' => NULL,
    'username' => 'ayodya.rizdinda',
    'email' => 'ayodya.rizdinda@motiva.local',
    'roles' => 
    array (
      0 => 'HR',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  16 => 
  array (
    'identity_number' => '125700296',
    'name' => 'Basni Rusminadi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'basni.rusminadi',
    'email' => 'basni.rusminadi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  17 => 
  array (
    'identity_number' => '125980056',
    'name' => 'Chairunnisa',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DS-QA-R1',
    'manager_nip' => 'PGN-004',
    'username' => 'chairunnisa',
    'email' => 'chairunnisa@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  18 => 
  array (
    'identity_number' => '126060004',
    'name' => 'Damar Firmansyah',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'damar.firmansyah',
    'email' => 'damar.firmansyah@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  19 => 
  array (
    'identity_number' => '125920297',
    'name' => 'Darmadi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'darmadi',
    'email' => 'darmadi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  20 => 
  array (
    'identity_number' => '125840284',
    'name' => 'Dedi Irawan',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'dedi.irawan',
    'email' => 'dedi.irawan@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  21 => 
  array (
    'identity_number' => '125890300',
    'name' => 'Denny Sukmawan',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'DRV',
    'manager_nip' => 'NO-20001',
    'username' => 'denny.sukmawan',
    'email' => 'denny.sukmawan@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  22 => 
  array (
    'identity_number' => '125990057',
    'name' => 'Dewi Fitriana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R1',
    'manager_nip' => 'PGN-004',
    'username' => 'dewi.fitriana',
    'email' => 'dewi.fitriana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  23 => 
  array (
    'identity_number' => '125960268',
    'name' => 'Diah Nur Cahyani',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'diah.cahyani',
    'email' => 'diah.cahyani@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  24 => 
  array (
    'identity_number' => '125900274',
    'name' => 'Didi Riyadi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'didi.riyadi',
    'email' => 'didi.riyadi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  25 => 
  array (
    'identity_number' => 'PGN-004',
    'name' => 'Didiet Pradityo',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SPV',
    'manager_nip' => 'PGN-002',
    'username' => 'didiet.pradityo',
    'email' => 'didiet.pradityo@motiva.com',
    'roles' => 
    array (
      0 => 'Supervisor',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  26 => 
  array (
    'identity_number' => '126990002',
    'name' => 'Dini Tiara',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-ABD',
    'manager_nip' => 'PGN-004',
    'username' => 'dini.tiara',
    'email' => 'dini.tiara@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  27 => 
  array (
    'identity_number' => '125760058',
    'name' => 'Dolly Ravindra',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SAP-PGN',
    'manager_nip' => 'PGN-003',
    'username' => 'dolly.ravindra',
    'email' => 'dolly.ravindra@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  28 => 
  array (
    'identity_number' => '125980059',
    'name' => 'Dzaki Fatchur Rachman',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'PRG-NPO',
    'manager_nip' => 'PGN-003',
    'username' => 'dzaki.rachman',
    'email' => 'dzaki.rachman@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  29 => 
  array (
    'identity_number' => '126980052',
    'name' => 'Erma Karina',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'ADM-NO',
    'manager_nip' => NULL,
    'username' => 'erma.karina',
    'email' => 'erma.karina@motiva.local',
    'roles' => 
    array (
      0 => 'HR',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  30 => 
  array (
    'identity_number' => '125040290',
    'name' => 'Ezra Maulana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'NO',
    'manager_nip' => 'PGN-005',
    'username' => 'ezra.maulana',
    'email' => 'ezra.maulana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  31 => 
  array (
    'identity_number' => '125970060',
    'name' => 'Fatikunada',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-NS-R3',
    'manager_nip' => 'PGN-004',
    'username' => 'fatikunada',
    'email' => 'fatikunada@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  32 => 
  array (
    'identity_number' => '125950269',
    'name' => 'Febry Ramadhan Somantri',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'febry.somantri',
    'email' => 'febry.somantri@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  33 => 
  array (
    'identity_number' => '125890061',
    'name' => 'Fikri Achmad',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SA-ALL',
    'manager_nip' => 'PGN-003',
    'username' => 'fikri.achmad',
    'email' => 'fikri.achmad@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  34 => 
  array (
    'identity_number' => '125930271',
    'name' => 'Firmansyah Choria Rizki',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'firmansyah.rizki',
    'email' => 'firmansyah.rizki@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  35 => 
  array (
    'identity_number' => '126060047',
    'name' => 'Hafiz Ikhwan Muzakky',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'hafiz.muzakky',
    'email' => 'hafiz.muzakky@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  36 => 
  array (
    'identity_number' => '125750298',
    'name' => 'Heriyanto Kamarudin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'heriyanto.kamarudin',
    'email' => 'heriyanto.kamarudin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  37 => 
  array (
    'identity_number' => 'PGN-001',
    'name' => 'Herry Rachmadi',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DIV-AIMS',
    'manager_nip' => NULL,
    'username' => 'herry.rachmadi',
    'email' => 'herry.rachmadi@pgn.co.id',
    'roles' => 
    array (
      0 => 'Division Head',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  38 => 
  array (
    'identity_number' => '125900275',
    'name' => 'Heru Widodo',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'heru.widodo',
    'email' => 'heru.widodo@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 5730000,
    'position_allowance' => 900000,
    'overtime_work_mode' => 'non_shift',
  ),
  39 => 
  array (
    'identity_number' => '125890279',
    'name' => 'Iis Ismail',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'iis.ismail',
    'email' => 'iis.ismail@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  40 => 
  array (
    'identity_number' => '125010062',
    'name' => 'Ika Novia Taryuni',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'ika.taryuni',
    'email' => 'ika.taryuni@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  41 => 
  array (
    'identity_number' => 'PGN-003',
    'name' => 'Ikhsan Aditya Wardana',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SPV',
    'manager_nip' => 'PGN-002',
    'username' => 'ikhsan.wardana',
    'email' => 'ikhsan.wardana@motiva.com',
    'roles' => 
    array (
      0 => 'Supervisor',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  42 => 
  array (
    'identity_number' => '126950051',
    'name' => 'Ikhwan Eka Saputra',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'ikhwan.saputra',
    'email' => 'ikhwan.saputra@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  43 => 
  array (
    'identity_number' => '126770053',
    'name' => 'Imam Yulianto',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'imam.yulianto',
    'email' => 'imam.yulianto@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  44 => 
  array (
    'identity_number' => '126780025',
    'name' => 'Jufraini',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'ODT-DIG',
    'manager_nip' => 'PGN-004',
    'username' => 'jufraini',
    'email' => 'jufraini@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  45 => 
  array (
    'identity_number' => 'PGN-005',
    'name' => 'Kartini Tetty Erawati Pandiangan',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'SR-EXP-GSOR-1',
    'manager_nip' => 'PGN-001',
    'username' => 'kartini.pandiangan',
    'email' => 'kartini.pandiangan@motiva.com',
    'roles' => 
    array (
      0 => 'Manager',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  46 => 
  array (
    'identity_number' => '125000005',
    'name' => 'Khairul Khitam',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'BDH-PKJ',
    'manager_nip' => NULL,
    'username' => 'khairul.khitam',
    'email' => 'khairul.khitam@pkj.co.id',
    'roles' => 
    array (
      0 => 'Manager',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  47 => 
  array (
    'identity_number' => '125940270',
    'name' => 'Kurnia Aidi Setiawan',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'kurnia.setiawan',
    'email' => 'kurnia.setiawan@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  48 => 
  array (
    'identity_number' => '125950064',
    'name' => 'Lutfiana Damayanti',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DS-QA-R3',
    'manager_nip' => 'PGN-004',
    'username' => 'lutfiana.damayanti',
    'email' => 'lutfiana.damayanti@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  49 => 
  array (
    'identity_number' => 'PGN-002',
    'name' => 'M Nuramzan Iftari',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SR-EXP-IIS',
    'manager_nip' => 'PGN-001',
    'username' => 'nuramzan.iftari',
    'email' => 'nuramzan.iftari@motiva.com',
    'roles' => 
    array (
      0 => 'Manager',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  50 => 
  array (
    'identity_number' => 'NO-20001',
    'name' => 'Mahar Prasetyo',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'SR-EXP-GTOST',
    'manager_nip' => NULL,
    'username' => 'mahar.prasetyo',
    'email' => 'mahar.prasetyo@motiva.com',
    'roles' => 
    array (
      0 => 'Manager',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  51 => 
  array (
    'identity_number' => '125970065',
    'name' => 'Maria Ulfah',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SEK-KTR',
    'manager_nip' => 'PGN-003',
    'username' => 'maria.ulfah',
    'email' => 'maria.ulfah@motiva.com',
    'roles' => 
    array (
      0 => 'HR',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  52 => 
  array (
    'identity_number' => 'STF01',
    'name' => 'Mas Staff',
    'organization_code' => 'PGN',
    'department_code' => 'MESI',
    'work_area_code' => NULL,
    'position_code' => 'STF',
    'manager_nip' => NULL,
    'username' => NULL,
    'email' => NULL,
    'roles' => 
    array (
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  53 => 
  array (
    'identity_number' => '125940292',
    'name' => 'Maulana Ibrahim',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'DRV',
    'manager_nip' => 'PGN-005',
    'username' => 'maulana.ibrahim',
    'email' => 'maulana.ibrahim@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  54 => 
  array (
    'identity_number' => '125980139',
    'name' => 'Mita Septiana',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R1',
    'manager_nip' => 'PGN-004',
    'username' => 'mita.septiana',
    'email' => 'mita.septiana@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  55 => 
  array (
    'identity_number' => '125890066',
    'name' => 'Muhajirin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'SAP-SHG',
    'manager_nip' => 'PGN-003',
    'username' => 'muhajirin',
    'email' => 'muhajirin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  56 => 
  array (
    'identity_number' => '125890277',
    'name' => 'Muhammad Fariz Khoiruddin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'muhammad.khoiruddin',
    'email' => 'muhammad.khoiruddin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  57 => 
  array (
    'identity_number' => '125830285',
    'name' => 'Muhammad Ruswenda',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'muhammad.ruswenda',
    'email' => 'muhammad.ruswenda@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  58 => 
  array (
    'identity_number' => '125920299',
    'name' => 'Nasoro Abdah',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'DRV',
    'manager_nip' => 'NO-20001',
    'username' => 'nasoro.abdah',
    'email' => 'nasoro.abdah@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  59 => 
  array (
    'identity_number' => '125830287',
    'name' => 'Ninoy Renato Harahap',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'NO',
    'manager_nip' => 'PGN-005',
    'username' => 'ninoy.harahap',
    'email' => 'ninoy.harahap@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  60 => 
  array (
    'identity_number' => '125960067',
    'name' => 'Novi Dwi Astuti',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'PRG-BI-SHP',
    'manager_nip' => 'PGN-003',
    'username' => 'novi.astuti',
    'email' => 'novi.astuti@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  61 => 
  array (
    'identity_number' => '125890068',
    'name' => 'Novyan Hari Santoso',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'PRG-BI-SHG',
    'manager_nip' => 'PGN-003',
    'username' => 'novyan.santoso',
    'email' => 'novyan.santoso@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  62 => 
  array (
    'identity_number' => '125970070',
    'name' => 'Nuril Syahida',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'nuril.syahida',
    'email' => 'nuril.syahida@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  63 => 
  array (
    'identity_number' => '125710291',
    'name' => 'Nya Agam',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'DRV',
    'manager_nip' => 'PGN-005',
    'username' => 'nya.agam',
    'email' => 'nya.agam@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  64 => 
  array (
    'identity_number' => '125900071',
    'name' => 'Panji Abyul Novian',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'MGR-KTR',
    'manager_nip' => 'PGN-003',
    'username' => 'panji.novian',
    'email' => 'panji.novian@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  65 => 
  array (
    'identity_number' => '126010139',
    'name' => 'Rachma Dewi Zulkarnain',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R3',
    'manager_nip' => 'PGN-004',
    'username' => 'rachma.zulkarnain',
    'email' => 'rachma.zulkarnain@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  66 => 
  array (
    'identity_number' => '125860281',
    'name' => 'Ridha Umri',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'ridha.umri',
    'email' => 'ridha.umri@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  67 => 
  array (
    'identity_number' => '125980072',
    'name' => 'Risa Erfianti',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R3',
    'manager_nip' => 'PGN-004',
    'username' => 'risa.erfianti',
    'email' => 'risa.erfianti@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  68 => 
  array (
    'identity_number' => '126000046',
    'name' => 'Rizki Firdaus',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'DRV',
    'manager_nip' => 'PGN-005',
    'username' => 'rizki.firdaus',
    'email' => 'rizki.firdaus@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  69 => 
  array (
    'identity_number' => '125910073',
    'name' => 'Rizki Sandy',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DNS-QA-R3',
    'manager_nip' => 'PGN-004',
    'username' => 'rizki.sandy',
    'email' => 'rizki.sandy@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  70 => 
  array (
    'identity_number' => '125870280',
    'name' => 'Rony Prastyo Raharjo',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'rony.raharjo',
    'email' => 'rony.raharjo@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  71 => 
  array (
    'identity_number' => '126940031',
    'name' => 'Ruth M E Manarung',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'ADM-NO',
    'manager_nip' => NULL,
    'username' => 'ruth.manarung',
    'email' => 'ruth.manarung@motiva.local',
    'roles' => 
    array (
      0 => 'HR',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  72 => 
  array (
    'identity_number' => '125830286',
    'name' => 'Sabda Oing',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'sabda.oing',
    'email' => 'sabda.oing@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  73 => 
  array (
    'identity_number' => '125900078',
    'name' => 'Saifudin Zuhri',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'PRG-MCP',
    'manager_nip' => 'PGN-003',
    'username' => 'saifudin.zuhri',
    'email' => 'saifudin.zuhri@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  74 => 
  array (
    'identity_number' => '125880074',
    'name' => 'Saldy Michael',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-NS-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'saldy.michael',
    'email' => 'saldy.michael@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  75 => 
  array (
    'identity_number' => '125980126',
    'name' => 'Salma Hayati Inda Robbi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'OBD-S-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'salma.robbi',
    'email' => 'salma.robbi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  76 => 
  array (
    'identity_number' => '125850282',
    'name' => 'Samsudin',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'samsudin',
    'email' => 'samsudin@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  77 => 
  array (
    'identity_number' => '125880075',
    'name' => 'Shahriar Aditya Putra',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DNS-QA-R1',
    'manager_nip' => 'PGN-004',
    'username' => 'shahriar.putra',
    'email' => 'shahriar.putra@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  78 => 
  array (
    'identity_number' => '125810302',
    'name' => 'Sigit Adhy Wibowo',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'DRV',
    'manager_nip' => 'NO-20001',
    'username' => 'sigit.wibowo',
    'email' => 'sigit.wibowo@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  79 => 
  array (
    'identity_number' => '125960076',
    'name' => 'Siti Fatimah',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DS-QA-R2',
    'manager_nip' => 'PGN-004',
    'username' => 'siti.fatimah',
    'email' => 'siti.fatimah@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  80 => 
  array (
    'identity_number' => '126910050',
    'name' => 'Sutikno',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DRV',
    'manager_nip' => 'PGN-002',
    'username' => 'sutikno',
    'email' => 'sutikno@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  81 => 
  array (
    'identity_number' => '125770077',
    'name' => 'Triyono',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'JKT',
    'position_code' => 'DRV',
    'manager_nip' => 'PGN-002',
    'username' => 'triyono',
    'email' => 'triyono@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  82 => 
  array (
    'identity_number' => '125850283',
    'name' => 'Windi Santoso',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'MES',
    'position_code' => 'NO',
    'manager_nip' => 'PGN-005',
    'username' => 'windi.santoso',
    'email' => 'windi.santoso@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  83 => 
  array (
    'identity_number' => '125960289',
    'name' => 'Yokawa Fajar Setiawan',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BJN',
    'position_code' => 'NO',
    'manager_nip' => 'NO-20001',
    'username' => 'yokawa.setiawan',
    'email' => 'yokawa.setiawan@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  84 => 
  array (
    'identity_number' => '126850026',
    'name' => 'Yudiawan Efendi',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'DRV',
    'manager_nip' => NULL,
    'username' => 'yudiawan.efendi',
    'email' => 'yudiawan.efendi@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  85 => 
  array (
    'identity_number' => '125900301',
    'name' => 'Yusuf Ramdani',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'BIT',
    'position_code' => 'NO',
    'manager_nip' => NULL,
    'username' => 'yusuf.ramdani',
    'email' => 'yusuf.ramdani@motiva.com',
    'roles' => 
    array (
      0 => 'Staff',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
  86 => 
  array (
    'identity_number' => '19150787',
    'name' => 'Zanuar Kriswanto',
    'organization_code' => 'PKJ',
    'department_code' => 'MESI',
    'work_area_code' => 'SUB',
    'position_code' => 'AS-GSOR',
    'manager_nip' => NULL,
    'username' => 'zanuar.kriswanto',
    'email' => 'zanuar.kriswanto@motiva.com',
    'roles' => 
    array (
      0 => 'Manager',
    ),
    'base_salary' => 0,
    'position_allowance' => 0,
    'overtime_work_mode' => 'non_shift',
  ),
);

        foreach ($organizations as $org) {
            Organization::updateOrCreate(
                ['code' => $org['code']],
                ['name' => $org['name']]
            );
        }

        foreach ($departments as $dept) {
            $org = Organization::where('code', $dept['organization_code'])->first() ?? Organization::first();
            Department::updateOrCreate(
                ['code' => $dept['code']],
                [
                    'organization_id' => $org?->id,
                    'name' => $dept['name'],
                ]
            );
        }

        foreach ($positions as $pos) {
            Position::updateOrCreate(
                ['code' => $pos['code']],
                [
                    'name' => $pos['name'],
                    'level' => $pos['level'],
                ]
            );
        }

        foreach ($workAreas as $area) {
            $dept = Department::where('code', $area['department_code'])->first() ?? Department::first();
            WorkArea::updateOrCreate(
                ['code' => $area['code']],
                [
                    'department_id' => $dept?->id,
                    'name' => $area['name'],
                ]
            );
        }

        $defaultPasswordHash = Hash::make('password');

        foreach ($employees as $empData) {
            $user = null;
            if (! empty($empData['email']) || ! empty($empData['username'])) {
                $username = $empData['username'] ?: Str::slug($empData['name'], '.');
                $emailLocal = Str::slug($username, '.') ?: 'user';
                $email = $empData['email'] ?: "{$emailLocal}@motiva.local";

                $user = User::where('email', $email)
                    ->when($username, fn ($q) => $q->orWhere('username', $username))
                    ->first();

                if (! $user) {
                    $user = User::create([
                        'name' => $empData['name'],
                        'username' => $username,
                        'email' => $email,
                        'password' => $defaultPasswordHash,
                        'email_verified_at' => now(),
                    ]);
                } else {
                    $user->update([
                        'name' => $empData['name'],
                        'username' => $username,
                        'email' => $email,
                    ]);
                }

                if (! empty($empData['roles'])) {
                    foreach ($empData['roles'] as $roleName) {
                        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
                    }
                    $user->syncRoles($empData['roles']);
                }
            }

            $org = Organization::where('code', $empData['organization_code'])->first() ?? Organization::first();
            $dept = Department::where('code', $empData['department_code'])->first() ?? Department::first();
            $area = $empData['work_area_code'] ? WorkArea::where('code', $empData['work_area_code'])->first() : null;
            $pos = Position::where('code', $empData['position_code'])->first() ?? Position::first();

            Employee::updateOrCreate(
                ['identity_number' => $empData['identity_number']],
                [
                    'user_id' => $user?->id,
                    'organization_id' => $org?->id,
                    'department_id' => $dept?->id,
                    'work_area_id' => $area?->id,
                    'position_id' => $pos?->id,
                    'name' => $empData['name'],
                    'base_salary' => $empData['base_salary'],
                    'position_allowance' => $empData['position_allowance'],
                    'overtime_work_mode' => $empData['overtime_work_mode'],
                ]
            );
        }

        // Second pass: resolve manager_id and work_area coordinator_employee_id by NIP
        foreach ($employees as $empData) {
            if (empty($empData['manager_nip'])) {
                continue;
            }
            $emp = Employee::where('identity_number', $empData['identity_number'])->first();
            $mgr = Employee::where('identity_number', $empData['manager_nip'])->first();
            if ($emp && $mgr) {
                $emp->update(['manager_id' => $mgr->id]);
            }
        }

        foreach ($workAreas as $area) {
            if (empty($area['coordinator_nip'])) {
                continue;
            }
            $wa = WorkArea::where('code', $area['code'])->first();
            $coord = Employee::where('identity_number', $area['coordinator_nip'])->first();
            if ($wa && $coord) {
                $wa->update(['coordinator_employee_id' => $coord->id]);
            }
        }
    }
}