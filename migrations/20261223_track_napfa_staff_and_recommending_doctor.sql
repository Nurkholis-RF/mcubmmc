ALTER TABLE `napfa_results`
    ADD COLUMN `petugas_input` VARCHAR(100) NULL AFTER `dokter_pemeriksa`,
    ADD COLUMN `dokter_rekomendasi` VARCHAR(20) NULL AFTER `petugas_input`;
