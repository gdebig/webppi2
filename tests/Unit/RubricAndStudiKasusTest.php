<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Legacy\LegacyImportService;
use App\Services\Recap\StudiKasusCalculator;
use App\Services\Scoring\RubricResolver;
use Tests\Support\TestCase;

final class RubricAndStudiKasusTest extends TestCase
{
    public function test_rubric_I2_education_uses_bakuan_without_extra_level_4(): void
    {
        $resolver = $this->app->make(RubricResolver::class);

        $s1High = $resolver->suggest('1.2', ['degree_code' => 's1', 'gpa' => 3.85]);
        self::assertSame(2, $s1High['p']);
        self::assertSame(3, $s1High['q']);
        self::assertSame(3, $s1High['r']);
        self::assertSame(18, $s1High['t']);

        $s3Low = $resolver->suggest('1.2', ['degree_code' => 's3', 'gpa' => 2.80]);
        self::assertSame(4, $s3Low['p']);
        self::assertSame(2, $s3Low['q']);
        self::assertSame(2, $s3Low['r']);
        self::assertSame(16, $s3Low['t']);
    }

    public function test_rubric_I3_organization_pii_per_student_and_lokal_fixed(): void
    {
        $resolver = $this->app->make(RubricResolver::class);

        // Anggota PII mendapat P = 4, Pimpinan Q = 4, Lokal R = 1 (menutup bug Loc/Lok)
        $pii = $resolver->suggest('1.3', ['position_code' => 'pimpinan', 'org_level_code' => 'lokal'], ['is_pii_member' => 1, 'org_count' => 2]);
        self::assertSame(4, $pii['p']);
        self::assertSame(4, $pii['q']);
        self::assertSame(1, $pii['r']);
        self::assertSame(16, $pii['t']);

        // Non-PII dengan 2 organisasi mendapat P = 1 (menutup bug B5/D11)
        $nonPii = $resolver->suggest('1.3', ['position_code' => 'anggota', 'org_level_code' => 'internasional'], ['is_pii_member' => 0, 'org_count' => 2]);
        self::assertSame(1, $nonPii['p']);
        self::assertSame(2, $nonPii['q']);
        self::assertSame(4, $nonPii['r']);
    }

    public function test_rubric_I4_I5_I6_III_IV_V1_V2_V3_V4_VI_and_direct_II(): void
    {
        $resolver = $this->app->make(RubricResolver::class);

        // I.4 Penghargaan
        $i4 = $resolver->suggest('1.4', ['award_level_code' => 'utama', 'institute_level_code' => 'internasional']);
        self::assertSame([1, 4, 4, 16], [$i4['p'], $i4['q'], $i4['r'], $i4['t']]);

        // I.5 & I.6 Pelatihan/Sertifikat > 240 jam (lbh240 -> P=4, Q=2, Lanjut R=3)
        $i5 = $resolver->suggest('1.5', ['hours_code' => 'lbh240', 'level_code' => 'lanjut']);
        self::assertSame([4, 2, 3, 24], [$i5['p'], $i5['q'], $i5['r'], $i5['t']]);
        $i6 = $resolver->suggest('1.6', ['hours_code' => 'smp100', 'level_code' => 'dasar']);
        self::assertSame([2, 2, 2, 8], [$i6['p'], $i6['q'], $i6['r'], $i6['t']]);

        // II.1 & II.2 Rubrik T langsung
        self::assertTrue($resolver->isValidDirectScore('sangat_baik', 64));
        self::assertFalse($resolver->isValidDirectScore('sangat_baik', 63));
        self::assertTrue($resolver->isValidDirectScore('baik', 55));
        self::assertTrue($resolver->isValidDirectScore('sedang', 40));
        self::assertTrue($resolver->isValidDirectScore('kurang', 20));
        self::assertFalse($resolver->isValidDirectScore('kurang', 35));

        // III Kualifikasi Profesional (lbh10 -> P=4, pengarah -> Q=4, lbh10m -> R=4 => T=64)
        $iii = $resolver->suggest('3', ['duration_code' => 'lbh10', 'position_code' => 'pengarah', 'project_value_code' => 'lbh10m']);
        self::assertSame([4, 4, 4, 64], [$iii['p'], $iii['q'], $iii['r'], $iii['t']]);

        // IV Pengalaman Mengajar
        $iv = $resolver->suggest('4', ['period_code' => 'smp14', 'position_code' => 'pengajar', 'sks_code' => 'sks4']);
        self::assertSame([2, 2, 3, 12], [$iv['p'], $iv['q'], $iv['r'], $iv['t']]);

        // V.1 Karya Tulis & V.2 Keynote = 4 (menutup bug B6)
        $v1 = $resolver->suggest('5.1', ['media_level_code' => 'internasional', 'difficulty_code' => 'sangat_tinggi']);
        self::assertSame([1, 4, 4, 16], [$v1['p'], $v1['q'], $v1['r'], $v1['t']]);
        $v2 = $resolver->suggest('5.2', ['level_code' => 'keynote', 'difficulty_code' => 'tinggi']);
        self::assertSame([1, 4, 3, 12], [$v2['p'], $v2['q'], $v2['r'], $v2['t']]);

        // V.3 Seminar & V.4 Inovasi
        $v3 = $resolver->suggest('5.3', ['level_code' => 'nasional', 'difficulty_code' => 'sedang']);
        self::assertSame([1, 2, 2, 4], [$v3['p'], $v3['q'], $v3['r'], $v3['t']]);
        $v4 = $resolver->suggest('5.4', ['pub_level_code' => 'internasional', 'difficulty_code' => 'tinggi']);
        self::assertSame([1, 4, 3, 12], [$v4['p'], $v4['q'], $v4['r'], $v4['t']]);

        // VI Bahasa
        $vi = $resolver->suggest('6', ['lang_type_code' => 'asing', 'verbal_skill_code' => 'aktif'], ['lang_count' => 3]);
        self::assertSame([3, 3, 3, 27], [$vi['p'], $vi['q'], $vi['r'], $vi['t']]);
    }

    public function test_studi_kasus_calculator_uses_configured_weights(): void
    {
        $calc = $this->app->make(StudiKasusCalculator::class);
        // Bobot default: portfolio 0.60, innovation 0.20, pk 0.20
        $res = $calc->calculate(40.0, 30.0, 50.0);
        // 40*0.6 + 30*0.2 + 50*0.2 = 24 + 6 + 10 = 40.0
        self::assertSame(40.0, $res['value']);

        // Normalisasi saat inovasi kosong: (40*0.6 + 50*0.2) / 0.8 = 34 / 0.8 = 42.5
        $res2 = $calc->calculate(40.0, null, 50.0);
        self::assertSame(42.5, $res2['value']);
    }

    public function test_legacy_import_enum_and_role_normalizers(): void
    {
        self::assertSame('lokal', LegacyImportService::normalizeLegacyEnum('org_level', 'Loc'));
        self::assertSame('lokal', LegacyImportService::normalizeLegacyEnum('org_level', ''));
        self::assertSame('lbh10', LegacyImportService::normalizeLegacyEnum('qual_duration', 'lbih10'));
        self::assertSame('lbh240', LegacyImportService::normalizeLegacyEnum('training_hours', 'lbih240'));
        self::assertSame('sangat_tinggi', LegacyImportService::normalizeLegacyEnum('difficulty_level', 'stin'));
        self::assertSame('keynote', LegacyImportService::normalizeLegacyEnum('seminar_level', 'Inv'));

        self::assertSame(['superadmin', 'admin', 'dosen'], LegacyImportService::mapLegacyTipeUser('yyyn', 'aktif'));
        self::assertSame(['admin_pii'], LegacyImportService::mapLegacyTipeUser('nynn', 'pii_jabar'));
        self::assertSame(['calon'], LegacyImportService::mapLegacyTipeUser('nnny', 'baru'));
        self::assertSame(['mahasiswa'], LegacyImportService::mapLegacyTipeUser('nnny', 'diterima'));
    }
}
