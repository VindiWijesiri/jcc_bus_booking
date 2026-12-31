-- ============================================================================
-- JCC.LK - Replace BUS-01..04 & EXPRESS 01..04 with Actual Vehicle Numbers
-- Safe, idempotent migration (preserves all foreign keys, bookings, routes & GPS)
-- ============================================================================

UPDATE buses
SET bus_code = 'NC 7431',
    service_name = 'JAYATHISSA LANKA EXPRESS – NC 7431'
WHERE id = 1 OR registration_no LIKE '%7431%';

UPDATE buses
SET bus_code = 'ND 3774',
    service_name = 'JAYATHISSA LANKA EXPRESS – ND 3774'
WHERE id = 2 OR registration_no LIKE '%3774%';

UPDATE buses
SET bus_code = 'HW 9897',
    service_name = 'JAYATHISSA LANKA EXPRESS – HW 9897'
WHERE id = 3 OR registration_no LIKE '%9897%';

UPDATE buses
SET bus_code = 'NF 1881',
    service_name = 'JAYATHISSA LANKA EXPRESS – NF 1881'
WHERE id = 4 OR registration_no LIKE '%1881%';

UPDATE routes
SET route_name = REPLACE(route_name, '(Bus 02)', '(ND 3774)'),
    description = REPLACE(description, 'EXPRESS 02', 'EXPRESS – ND 3774')
WHERE bus_id = 2 OR route_name LIKE '%Bus 02%';

UPDATE routes
SET route_name = REPLACE(route_name, '(Bus 03)', '(HW 9897)'),
    description = REPLACE(description, 'EXPRESS 03', 'EXPRESS – HW 9897')
WHERE bus_id = 3 OR route_name LIKE '%Bus 03%';

UPDATE notifications
SET title = REPLACE(REPLACE(REPLACE(REPLACE(title, 'Bus 04', 'NF 1881'), 'Bus 03', 'HW 9897'), 'Bus 02', 'ND 3774'), 'Bus 01', 'NC 7431'),
    message = REPLACE(REPLACE(REPLACE(REPLACE(message, 'EXPRESS 04', 'EXPRESS – NF 1881'), 'EXPRESS 03', 'EXPRESS – HW 9897'), 'EXPRESS 02', 'EXPRESS – ND 3774'), 'EXPRESS 01', 'EXPRESS – NC 7431')
WHERE title LIKE '%Bus 0%' OR message LIKE '%EXPRESS 0%';

UPDATE faqs
SET answer = REPLACE(REPLACE(REPLACE(REPLACE(
    REPLACE(REPLACE(REPLACE(REPLACE(answer,
        'JAYATHISSA LANKA EXPRESS 04', 'JAYATHISSA LANKA EXPRESS – NF 1881'),
        'JAYATHISSA LANKA EXPRESS 03', 'JAYATHISSA LANKA EXPRESS – HW 9897'),
        'JAYATHISSA LANKA EXPRESS 02', 'JAYATHISSA LANKA EXPRESS – ND 3774'),
        'JAYATHISSA LANKA EXPRESS 01', 'JAYATHISSA LANKA EXPRESS – NC 7431'),
        'Express 04', 'NF 1881'),
        'Express 03', 'HW 9897'),
        'Express 02', 'ND 3774'),
        'Express 01', 'NC 7431')
WHERE answer LIKE '%Express 0%' OR answer LIKE '%EXPRESS 0%';
