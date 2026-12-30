/* =====================================================================
 * JCC.LK - 80mm Bold Thermal Ticket Renderer & Bluetooth ESC/POS Engine
 * Matches official Jayathissa Lanka Intercity Express 80mm receipt layout.
 * Renders crisp English + Sinhala Unicode + scannable QR to a 576px canvas
 * (80mm @ 203 DPI), then outputs:
 *   1) Direct Web Bluetooth (BLE GATT) ESC/POS raster bitmap
 *   2) RawBT Android Bluetooth/USB Intent (`rawbt:base64,...`)
 *   3) Browser 80mm Print Preview
 *   4) Crisp PNG download
 * ===================================================================== */
(function (global) {
    'use strict';

    var PAPER_WIDTH = 576; // 80mm @ 203 DPI (standard thermal printers)
    var MARGIN = 18;
    var INNER = PAPER_WIDTH - (MARGIN * 2);
    var savedBleChar = null;
    var savedBleDeviceName = '';

    function fmtMoney(v) {
        return Number(v || 0).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function fitText(ctx, text, maxWidth, startSize, minSize, weight, family) {
        var size = startSize;
        while (size > minSize) {
            ctx.font = weight + ' ' + size + 'px ' + family;
            if (ctx.measureText(text).width <= maxWidth) break;
            size -= 1;
        }
        return size;
    }

    function drawDashedLine(ctx, y, x1, x2) {
        ctx.save();
        ctx.strokeStyle = '#000000';
        ctx.lineWidth = 2.5;
        ctx.setLineDash([8, 6]);
        ctx.beginPath();
        ctx.moveTo(x1, y);
        ctx.lineTo(x2, y);
        ctx.stroke();
        ctx.restore();
    }

    function drawSolidLine(ctx, y, x1, x2, lw) {
        ctx.save();
        ctx.strokeStyle = '#000000';
        ctx.lineWidth = lw || 3;
        ctx.beginPath();
        ctx.moveTo(x1, y);
        ctx.lineTo(x2, y);
        ctx.stroke();
        ctx.restore();
    }

    function normalizeCoach(reg) {
        return String(reg || '')
            .replace(/^EP\s*[–-]\s*/i, '')
            .replace(/\s+/g, ' ')
            .replace(/(\w+)\s+(\d+)/, '$1 - $2')
            .trim();
    }

    /**
     * Renders the exact 80mm bold thermal receipt onto a canvas and returns the canvas.
     */
    function renderCanvas(t, targetCanvas) {
        var canvas = targetCanvas || document.createElement('canvas');
        var fontSans = '"Inter", "Manrope", "Noto Sans", Arial, sans-serif';
        var fontSi = '"Noto Sans Sinhala", "Iskoola Pota", "Nirmala UI", sans-serif';
        var paxFull = parseInt(t.pax_full || 0, 10);
        var paxHalf = parseInt(t.pax_half || 0, 10);
        var luggage = parseFloat(t.luggage_amount || 0);
        var totalPax = paxFull + paxHalf;
        var hasExtraLines = (paxHalf > 0 || luggage > 0);
        var height = hasExtraLines ? 1055 : 995;

        canvas.width = PAPER_WIDTH;
        canvas.height = height;
        var ctx = canvas.getContext('2d');

        // Pure crisp white thermal paper
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, PAPER_WIDTH, height);
        ctx.fillStyle = '#000000';
        ctx.textBaseline = 'top';

        var y = 14;
        var xL = MARGIN;
        var xR = PAPER_WIDTH - MARGIN;

        // ==== HEADER OUTER FRAME BOX ====
        var boxTop = y;
        var boxH = 196;
        ctx.lineWidth = 4;
        ctx.strokeStyle = '#000000';
        ctx.strokeRect(xL, boxTop, INNER, boxH);

        // Title: JAYATHISSA LANKA
        ctx.textAlign = 'center';
        fitText(ctx, 'JAYATHISSA LANKA', INNER - 28, 42, 26, '800', fontSans);
        ctx.fillText('JAYATHISSA LANKA', PAPER_WIDTH / 2, boxTop + 20);

        // Subtitle
        ctx.font = '700 18px ' + fontSans;
        ctx.fillText('INTERCITY EXPRESS  •  SRI LANKA', PAPER_WIDTH / 2, boxTop + 70);

        // Inner divider inside box
        drawSolidLine(ctx, boxTop + 102, xL, xR, 2);

        // COACH NO | NC - 7431
        ctx.textAlign = 'left';
        ctx.font = '700 19px ' + fontSans;
        ctx.fillText('COACH NO', xL + 16, boxTop + 118);

        ctx.textAlign = 'right';
        var coachLabel = normalizeCoach(t.coach_no || t.registration_no || 'NC-7431');
        fitText(ctx, coachLabel, INNER * 0.62, 34, 22, '900', fontSans);
        ctx.fillText(coachLabel, xR - 16, boxTop + 108);

        // Solid Black Banner: OFFICIAL E-TICKET • PAID
        var banY = boxTop + 150;
        var banH = 46;
        ctx.fillStyle = '#000000';
        ctx.fillRect(xL, banY, INNER, banH);
        ctx.fillStyle = '#FFFFFF';
        ctx.textAlign = 'center';
        var payBadge = String(t.payment_status || 'paid').toUpperCase();
        var banText = 'OFFICIAL E-TICKET  •  ' + (payBadge === 'FREE' ? 'PASS' : payBadge);
        ctx.font = '800 20px ' + fontSans;
        ctx.fillText(banText, PAPER_WIDTH / 2, banY + 13);

        ctx.fillStyle = '#000000';
        y = boxTop + boxH + 18;

        // ==== ISSUED BY / AUTHORIZED / TERMINAL ====
        var metaRows = [
            ['ISSUED BY', 'Jayathissa Lanka Ent. (Pvt) Ltd'],
            ['AUTHORIZED', String(t.conductor_name || 'Conductor')],
            ['TERMINAL', String(t.terminal_code || 'JCC-POS-01')]
        ];
        metaRows.forEach(function (row) {
            ctx.textAlign = 'left';
            ctx.font = '700 17px ' + fontSans;
            ctx.fillText(row[0], xL + 2, y);
            ctx.textAlign = 'right';
            fitText(ctx, row[1], INNER * 0.64, 18, 14, '800', fontSans);
            ctx.fillText(row[1], xR - 2, y);
            y += 28;
        });

        y += 4;
        drawDashedLine(ctx, y, xL, xR);
        y += 18;

        // ==== ROUTE (English + Sinhala Bold) ====
        ctx.textAlign = 'center';
        var routeEn = (t.boarding_en || '') + '  →  ' + (t.destination_en || '');
        fitText(ctx, routeEn, INNER - 12, 27, 17, '800', fontSans);
        ctx.fillText(routeEn, PAPER_WIDTH / 2, y);
        y += 38;

        var bSi = String(t.boarding_si || '').trim();
        var dSi = String(t.destination_si || '').trim();
        if (bSi || dSi) {
            var routeSi = (bSi || t.boarding_en || '') + '  →  ' + (dSi || t.destination_en || '');
            fitText(ctx, routeSi, INNER - 12, 24, 15, '700', fontSi);
            ctx.fillText(routeSi, PAPER_WIDTH / 2, y);
            y += 36;
        } else {
            y += 6;
        }

        // Subtitle: PASSENGERS: X PAX • STANDARD FARE
        var fareLbl = String(t.fare_type || 'standard').toUpperCase() + ' FARE';
        var paxTitle = 'PASSENGERS: ' + totalPax + ' PAX  •  ' + fareLbl;
        if (t.seat_note) {
            paxTitle += '  •  SEAT ' + t.seat_note;
        }
        fitText(ctx, paxTitle, INNER - 10, 17, 13, '800', fontSans);
        ctx.fillText(paxTitle, PAPER_WIDTH / 2, y);
        y += 30;

        // ==== REFERENCE / PAYMENT / DATE / TIME GRID ====
        drawSolidLine(ctx, y, xL, xR, 3);
        var gridTop = y;
        var midX = PAPER_WIDTH / 2;
        var midY = gridTop + 72;
        var gridBot = midY + 72;

        // Vertical dashed center divider
        ctx.save();
        ctx.strokeStyle = '#000000';
        ctx.lineWidth = 2;
        ctx.setLineDash([6, 5]);
        ctx.beginPath();
        ctx.moveTo(midX, gridTop + 4);
        ctx.lineTo(midX, gridBot - 4);
        ctx.stroke();
        ctx.restore();

        // Horizontal dashed middle divider
        drawDashedLine(ctx, midY, xL, xR);
        drawSolidLine(ctx, gridBot, xL, xR, 3);

        // Top-Left: REFERENCE
        ctx.textAlign = 'left';
        ctx.font = '700 15px ' + fontSans;
        ctx.fillText('REFERENCE', xL + 4, gridTop + 12);
        fitText(ctx, String(t.ticket_ref || ''), (INNER / 2) - 16, 22, 16, '900', fontSans);
        ctx.fillText(String(t.ticket_ref || ''), xL + 4, gridTop + 34);

        // Top-Right: PAYMENT
        ctx.fillText('PAYMENT', midX + 14, gridTop + 12);
        var payStr = String(t.payment_method || 'cash').toUpperCase() + ' / ' + String(t.payment_status || 'paid').toUpperCase();
        fitText(ctx, payStr, (INNER / 2) - 18, 22, 15, '900', fontSans);
        ctx.fillText(payStr, midX + 14, gridTop + 34);

        // Bottom-Left: DATE
        ctx.font = '700 15px ' + fontSans;
        ctx.fillText('DATE', xL + 4, midY + 12);
        ctx.font = '900 23px ' + fontSans;
        ctx.fillText(String(t.date_short || ''), xL + 4, midY + 34);

        // Bottom-Right: TIME
        ctx.font = '700 15px ' + fontSans;
        ctx.fillText('TIME', midX + 14, midY + 12);
        ctx.font = '900 23px ' + fontSans;
        ctx.fillText(String(t.time_short || ''), midX + 14, midY + 34);

        y = gridBot + 16;

        // ==== FARE BREAKDOWN ====
        var unitFare = parseFloat(t.unit_fare || 0);
        if (paxFull > 0) {
            ctx.textAlign = 'left';
            ctx.font = '800 19px ' + fontSans;
            ctx.fillText('TICKET (' + paxFull + ' PAX)', xL + 2, y);
            ctx.textAlign = 'right';
            ctx.fillText(fmtMoney(unitFare * paxFull), xR - 2, y);
            y += 28;
        }
        if (paxHalf > 0) {
            ctx.textAlign = 'left';
            ctx.font = '800 18px ' + fontSans;
            ctx.fillText('HALF / CHILD (' + paxHalf + ' PAX)', xL + 2, y);
            ctx.textAlign = 'right';
            ctx.fillText(fmtMoney((unitFare * 0.5) * paxHalf), xR - 2, y);
            y += 26;
        }
        if (luggage > 0) {
            ctx.textAlign = 'left';
            ctx.font = '800 18px ' + fontSans;
            ctx.fillText('LUGGAGE / BAGGAGE', xL + 2, y);
            ctx.textAlign = 'right';
            ctx.fillText(fmtMoney(luggage), xR - 2, y);
            y += 26;
        }

        drawDashedLine(ctx, y + 6, xL, xR);
        y += 22;

        // ==== HUGE BOLD TOTAL FARE ====
        ctx.textAlign = 'left';
        ctx.font = '900 26px ' + fontSans;
        ctx.fillText('TOTAL FARE', xL + 2, y + 10);

        ctx.textAlign = 'right';
        var totalStr = fmtMoney(t.total_fare);
        ctx.font = '900 40px ' + fontSans;
        var totalW = ctx.measureText(totalStr).width;
        ctx.fillText(totalStr, xR - 2, y);
        ctx.font = '800 22px ' + fontSans;
        ctx.fillText('Rs. ', xR - totalW - 6, y + 14);

        y += 58;
        drawSolidLine(ctx, y, xL, xR, 3);
        y += 18;

        // ==== QR CODE VERIFICATION ====
        var qrSize = 148;
        if (typeof global.qrcode === 'function' && t.verify_url) {
            try {
                var qr = global.qrcode(0, 'M');
                qr.addData(String(t.verify_url));
                qr.make();
                var count = qr.getModuleCount();
                var cell = qrSize / count;
                ctx.fillStyle = '#FFFFFF';
                ctx.fillRect(xL, y, qrSize, qrSize);
                ctx.fillStyle = '#000000';
                for (var r = 0; r < count; r++) {
                    for (var c = 0; c < count; c++) {
                        if (qr.isDark(r, c)) {
                            ctx.fillRect(
                                Math.floor(xL + c * cell),
                                Math.floor(y + r * cell),
                                Math.ceil(cell),
                                Math.ceil(cell)
                            );
                        }
                    }
                }
            } catch (e) {}
        }

        ctx.textAlign = 'left';
        ctx.fillStyle = '#000000';
        var qrTextX = xL + qrSize + 22;
        ctx.font = '900 21px ' + fontSans;
        ctx.fillText('TICKET VERIFICATION', qrTextX, y + 32);
        ctx.font = '700 17px ' + fontSans;
        ctx.fillText('Issued by Jayathissa Lanka.', qrTextX, y + 66);
        ctx.fillText('Retain until arrival.', qrTextX, y + 92);

        y += qrSize + 18;
        drawDashedLine(ctx, y, xL, xR);
        y += 18;

        // ==== CUSTOMER CARE FOOTER ====
        ctx.textAlign = 'center';
        ctx.font = '800 16px ' + fontSans;
        ctx.fillText('24/7 CUSTOMER CARE', PAPER_WIDTH / 2, y);
        y += 26;

        ctx.font = '900 32px ' + fontSans;
        ctx.fillText(String(t.support_phone || '078 39 700 39'), PAPER_WIDTH / 2, y);
        y += 42;

        drawDashedLine(ctx, y, xL, xR);
        y += 16;

        ctx.font = '700 17px ' + fontSans;
        ctx.fillText('www.jcc.lk  •  info@jcc.lk', PAPER_WIDTH / 2, y);
        y += 28;

        ctx.font = '900 20px ' + fontSans;
        ctx.fillText('THANK YOU FOR TRAVELLING', PAPER_WIDTH / 2, y);
        y += 42;

        // Crop canvas cleanly to exact final height
        if (y < canvas.height) {
            var imgData = ctx.getImageData(0, 0, PAPER_WIDTH, y);
            canvas.height = y;
            ctx.putImageData(imgData, 0, 0);
        }

        return canvas;
    }

    /**
     * Converts canvas pixels to ESC/POS 1-bit monochrome GS v 0 raster command + cut.
     */
    function canvasToEscPosBytes(canvas) {
        var ctx = canvas.getContext('2d');
        var width = canvas.width;
        var height = canvas.height;
        var bytesPerLine = Math.ceil(width / 8);
        var img = ctx.getImageData(0, 0, width, height).data;

        // Header: ESC @ (init), ESC a 1 (center), GS v 0 m xL xH yL yH
        var header = [
            0x1B, 0x40,
            0x1B, 0x61, 0x01,
            0x1D, 0x76, 0x30, 0x00,
            bytesPerLine & 0xFF, (bytesPerLine >> 8) & 0xFF,
            height & 0xFF, (height >> 8) & 0xFF
        ];
        // Footer: feed 4 lines + partial cut (GS V 66 0)
        var footer = [0x1B, 0x64, 0x04, 0x1D, 0x56, 0x42, 0x00];

        var rasterLen = bytesPerLine * height;
        var out = new Uint8Array(header.length + rasterLen + footer.length);
        out.set(header, 0);

        var offset = header.length;
        for (var y = 0; y < height; y++) {
            for (var xByte = 0; xByte < bytesPerLine; xByte++) {
                var byteVal = 0;
                for (var bit = 0; bit < 8; bit++) {
                    var x = xByte * 8 + bit;
                    if (x < width) {
                        var idx = (y * width + x) * 4;
                        var lum = img[idx] * 0.299 + img[idx + 1] * 0.587 + img[idx + 2] * 0.114;
                        // Threshold at 175 for bold dark thermal print output
                        if (lum < 175) {
                            byteVal |= (0x80 >> bit);
                        }
                    }
                }
                out[offset++] = byteVal;
            }
        }
        out.set(footer, offset);
        return out;
    }

    function bytesToBase64(bytes) {
        var binary = '';
        var chunk = 0x8000;
        for (var i = 0; i < bytes.length; i += chunk) {
            binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
        }
        return btoa(binary);
    }

    /**
     * Method 1: Android Classic Bluetooth / USB via free RawBT app intent (`rawbt:base64,...`).
     */
    function printRawBT(ticket) {
        var canvas = renderCanvas(ticket);
        var bytes = canvasToEscPosBytes(canvas);
        var b64 = bytesToBase64(bytes);
        // Trigger Android RawBT Thermal Printer Intent
        window.location.href = 'rawbt:base64,' + b64;
        return true;
    }

    /**
     * Method 2: Direct Web Bluetooth API (BLE 80mm thermal printers in Chrome Android / Desktop).
     */
    async function printWebBluetooth(ticket) {
        if (!navigator.bluetooth) {
            throw new Error('Web Bluetooth is not available in this browser. On Android, please use Chrome or tap "RawBT Bluetooth" instead.');
        }

        var canvas = renderCanvas(ticket);
        var bytes = canvasToEscPosBytes(canvas);

        if (!savedBleChar || !savedBleChar.service || !savedBleChar.service.device || !savedBleChar.service.device.gatt.connected) {
            var services = [
                '000018f0-0000-1000-8000-00805f9b34fb',
                '0000ff00-0000-1000-8000-00805f9b34fb',
                '49535343-fe7d-4ae5-8fa9-9fafd205e455',
                'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
                '0000ffe0-0000-1000-8000-00805f9b34fb'
            ];
            var device = await navigator.bluetooth.requestDevice({
                acceptAllDevices: true,
                optionalServices: services
            });
            var server = await device.gatt.connect();
            savedBleDeviceName = device.name || 'Bluetooth Printer';
            var writable = null;
            for (var s = 0; s < services.length; s++) {
                try {
                    var svc = await server.getPrimaryService(services[s]);
                    var chars = await svc.getCharacteristics();
                    for (var c = 0; c < chars.length; c++) {
                        if (chars[c].properties.write || chars[c].properties.writeWithoutResponse) {
                            writable = chars[c];
                            break;
                        }
                    }
                    if (writable) break;
                } catch (err) {}
            }
            if (!writable) {
                throw new Error('Connected to "' + savedBleDeviceName + '" but no writable thermal print service was found. Try "RawBT Bluetooth" for Classic SPP printers.');
            }
            savedBleChar = writable;
        }

        // Send in safe BLE chunks
        var chunkSize = 180;
        for (var i = 0; i < bytes.length; i += chunkSize) {
            var slice = bytes.slice(i, Math.min(i + chunkSize, bytes.length));
            if (savedBleChar.properties.writeWithoutResponse && savedBleChar.writeValueWithoutResponse) {
                await savedBleChar.writeValueWithoutResponse(slice);
            } else {
                await savedBleChar.writeValue(slice);
            }
            await new Promise(function (r) { setTimeout(r, 12); });
        }
        return savedBleDeviceName;
    }

    function downloadPng(ticket) {
        var canvas = renderCanvas(ticket);
        var a = document.createElement('a');
        a.download = 'JCC-Ticket-' + (ticket.ticket_ref || '80mm') + '.png';
        a.href = canvas.toDataURL('image/png');
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    global.JCCThermal = {
        renderCanvas: renderCanvas,
        canvasToEscPosBytes: canvasToEscPosBytes,
        printRawBT: printRawBT,
        printWebBluetooth: printWebBluetooth,
        downloadPng: downloadPng
    };
})(window);
