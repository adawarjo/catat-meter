USE catatmeter;
INSERT INTO meters(code,name,location,size_inch,serial_number,installed_at,initial_reading,tariff_tda,status,note) VALUES
('WM02-01','Gedung Utama','Jl. Merdeka 10','2','SN-20001','2024-01-15',80,3900,'aktif','Contoh data');
-- Contoh semester 1 tahun 2026: Desember 2025 sampai Mei 2026.
INSERT INTO meter_readings(meter_id,reading_month,reading_year,recorded_at,previous_reading,current_reading,usage_m3,condition_status,is_estimated,estimate_refs,tariff_tda,recorded_by,note) VALUES
(1,12,2025,'2026-01-01',80,100,20,'normal',0,'[]',3900,1,'Contoh normal'),
(1,1,2026,'2026-02-01',100,115,15,'normal',0,'[]',3900,1,'Contoh normal'),
(1,2,2026,'2026-03-01',115,130,15,'normal',0,'[]',3900,1,'Contoh normal'),
(1,3,2026,'2026-04-01',130,148,18,'normal',0,'[]',3900,1,'Contoh normal'),
(1,4,2026,'2026-05-01',148,160,12,'normal',0,'[]',3900,1,'Contoh normal'),
(1,5,2026,'2026-06-01',160,180,20,'normal',0,'[]',3900,1,'Contoh normal');
-- Total 100 m3 x 80% x Rp3.900 x 15% = Rp46.800.

