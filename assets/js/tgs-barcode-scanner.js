/**
 * TGS Barcode Scanner - Hybrid Engine v2
 *
 * Mục tiêu: quét EAN-13 (13 số) trên iPhone mà KHÔNG phải xoay ngang máy.
 *
 * Cách làm:
 *  - iOS      : zxing-wasm (ZXing C++ / WebAssembly) + pipeline camera tự
 *               kiểm soát:
 *                 • applyConstraints sau khi stream chạy: lấy nét liên tục,
 *                   phơi sáng liên tục, zoom số ~1.8x.
 *                 • Nút đèn flash (torch) khi phần cứng hỗ trợ.
 *                 • Chạm màn hình = lấy nét lại (single-shot rồi về continuous).
 *                 • CẮT đúng băng ngang giữa khung (khớp khung ngắm) rồi giải mã
 *                   trên phần đó — giữ nguyên pixel/vạch thay vì nén cả frame.
 *                 • Vòng nhanh chỉ EAN/UPC; vòng kỹ (0.5s/lần) thêm Code128 +
 *                   thử ảnh xoay 90° cho mã nằm dọc.
 *                 • Rung + bíp khi trúng, chặn bắn lặp trong 1.5s.
 *  - Android  : ưu tiên BarcodeDetector native (nhanh); thiếu thì rớt xuống
 *               cùng pipeline zxing-wasm ở trên.
 *  - Trình duyệt quá cũ: ZXing thuần JS (@zxing/library) như trước.
 *
 * LƯU Ý format: zxing-wasm v3 dùng chuỗi CÓ GẠCH NỐI ('EAN-13', 'UPC-A'...).
 * Truyền sai tên khiến thư viện quét MỌI format (kể cả 2D) => rất chậm.
 */
window.TGSBarcodeScanner = window.TGSBarcodeScanner || class TGSBarcodeScanner {
    constructor(options = {}) {
        this.options = {
            containerId: options.containerId || 'barcode-scanner',
            onSuccess: options.onSuccess || ((code) => console.log('Scanned:', code)),
            onError: options.onError || ((err) => console.error(err)),
            onStatusChange: options.onStatusChange || (() => {}),
        };

        this.isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent) ||
            (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

        this.codeReader = null;   // @zxing/library (legacy)
        this.detector = null;     // BarcodeDetector native (Android)
        this.videoElement = null;
        this.stream = null;
        this.track = null;
        this.isScanning = false;

        this.roiCanvas = null;
        this.roiCtx = null;
        this.loopHandle = null;
        this.usingRVFC = false;
        this._frameBusy = false;
        this.frameCount = 0;
        this.lastHardScanAt = 0;
        this.lastHit = { code: '', at: 0 };
        this.torchSupported = false;
        this.torchOn = false;
        this.audioCtx = null;
        this._tapHandler = null;
        this._overlayEls = null;
        this._triedWasm = false;
        this._triedLegacy = false;

        // Băng ngang giữa khung (khớp khung ngắm) — phần duy nhất được giải mã.
        this.ROI_W_RATIO = 0.82;
        this.ROI_H_RATIO = 0.34;
        // Không phóng to (upscale không thêm thông tin); chỉ chặn trần để
        // ImageData không quá lớn trên iPhone đời cũ.
        this.ROI_MAX_W = 1600;

        // EAN-13/EAN-8/UPC là ~90% ca bán lẻ -> vòng quét nhanh chỉ những mã này.
        this.FMT_RETAIL = ['EAN-13', 'EAN-8', 'UPC-A', 'UPC-E'];
        // Mã lô / mã định danh TGS (tgs_975230276...) là Code128 -> vòng quét kỹ.
        this.FMT_FULL = ['EAN-13', 'EAN-8', 'UPC-A', 'UPC-E', 'Code128', 'Code39', 'ITF'];
    }

    updateStatus(status, message) {
        try { this.options.onStatusChange(status, message); } catch (e) {}
    }

    async start() {
        if (this.isScanning) return;

        const hasNative = 'BarcodeDetector' in window;
        const hasWasm = !!(window.ZXingWASM && typeof window.ZXingWASM.readBarcodes === 'function');

        try {
            if (hasNative && !this.isIOS) {
                await this.startNative();
            } else if (hasWasm) {
                await this.startWasm();
            } else {
                await this.startLegacyZXing();
            }
        } catch (err) {
            console.error('[TGSScanner] start failed:', err);
            // Thử lần lượt các engine còn lại trước khi bó tay.
            if (hasWasm && !this._triedWasm) {
                this._triedWasm = true;
                try { await this.startWasm(); return; } catch (e) { console.warn('[TGSScanner] wasm fallback failed', e); }
            }
            if (!this._triedLegacy) {
                this._triedLegacy = true;
                try { await this.startLegacyZXing(); return; } catch (e) { console.warn('[TGSScanner] legacy fallback failed', e); }
            }
            this.updateStatus('error', err.message || 'Không thể mở camera. Vui lòng cấp quyền.');
            this.options.onError(err.message || 'camera_failed');
            this.isScanning = false;
        }
    }

    /* ============ CAMERA ============ */

    async openCamera(container) {
        container.style.position = 'relative';
        container.innerHTML = '';

        const video = document.createElement('video');
        video.id = 'tgs-scanner-video';
        video.style.width = '100%';
        video.style.height = '100%';
        video.style.objectFit = 'cover';
        video.style.display = 'block';
        video.autoplay = true;
        video.muted = true;
        video.playsInline = true;
        video.setAttribute('playsinline', 'true');
        video.setAttribute('autoplay', 'true');
        video.setAttribute('muted', 'true');
        container.appendChild(video);
        this.videoElement = video;

        const get = (c) => navigator.mediaDevices.getUserMedia(c);
        let stream;
        try {
            stream = await get({
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920 },
                    height: { ideal: 1080 },
                    frameRate: { ideal: 30 },
                },
            });
        } catch (e1) {
            // OverconstrainedError trên máy yếu -> bỏ hết ràng buộc kích thước.
            stream = await get({ audio: false, video: { facingMode: { ideal: 'environment' } } });
        }

        this.stream = stream;
        this.track = stream.getVideoTracks()[0] || null;
        video.srcObject = stream;
        await video.play();

        this.addOverlay(container);
        await this.tuneCamera();
        this.attachTapToFocus(container);
    }

    async tuneCamera() {
        const track = this.track;
        if (!track || typeof track.getCapabilities !== 'function') return;

        let caps = {};
        try { caps = track.getCapabilities() || {}; } catch (e) {}
        const advanced = [];

        if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
            advanced.push({ focusMode: 'continuous' });
        }
        if (Array.isArray(caps.exposureMode) && caps.exposureMode.includes('continuous')) {
            advanced.push({ exposureMode: 'continuous' });
        }
        if (Array.isArray(caps.whiteBalanceMode) && caps.whiteBalanceMode.includes('continuous')) {
            advanced.push({ whiteBalanceMode: 'continuous' });
        }
        // Zoom số ~1.8x: cho phép cầm máy ở khoảng cách LẤY NÉT ĐƯỢC mà mã vạch
        // vẫn lấp đầy khung ngắm. Không phải iPhone nào cũng expose 'zoom'.
        if (caps.zoom && typeof caps.zoom === 'object') {
            const want = 1.8;
            const zmin = caps.zoom.min || 1;
            const zmax = caps.zoom.max || 1;
            const z = Math.min(zmax, Math.max(zmin, want));
            if (z > zmin + 0.01) advanced.push({ zoom: z });
        }

        if (advanced.length) {
            try { await track.applyConstraints({ advanced }); } catch (e) {}
        }

        this.torchSupported = !!caps.torch;
        const torchBtn = this._overlayEls && this._overlayEls.torchBtn;
        if (torchBtn) torchBtn.style.display = this.torchSupported ? 'flex' : 'none';
    }

    async setTorch(on) {
        if (!this.track || !this.torchSupported) return;
        try {
            await this.track.applyConstraints({ advanced: [{ torch: !!on }] });
            this.torchOn = !!on;
            const btn = this._overlayEls && this._overlayEls.torchBtn;
            if (btn) btn.style.opacity = on ? '1' : '0.55';
        } catch (e) {}
    }

    attachTapToFocus(container) {
        const fn = async (ev) => {
            const track = this.track;
            if (!track || typeof track.getCapabilities !== 'function') return;
            let caps = {};
            try { caps = track.getCapabilities() || {}; } catch (e) {}
            try {
                if (Array.isArray(caps.focusMode) && caps.focusMode.includes('single-shot')) {
                    await track.applyConstraints({ advanced: [{ focusMode: 'single-shot' }] });
                }
                if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                    setTimeout(() => {
                        if (this.track) {
                            this.track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
                        }
                    }, 600);
                }
            } catch (e) {}
            this.pulseFocusRing(container, ev);
        };
        container.addEventListener('click', fn);
        this._tapHandler = { el: container, fn };
    }

    pulseFocusRing(container, ev) {
        try {
            const rect = container.getBoundingClientRect();
            const x = (ev.clientX || rect.left + rect.width / 2) - rect.left;
            const y = (ev.clientY || rect.top + rect.height / 2) - rect.top;
            const ring = document.createElement('div');
            ring.style.cssText =
                'position:absolute;left:' + (x - 30) + 'px;top:' + (y - 30) + 'px;width:60px;height:60px;' +
                'border:2px solid #ffd400;border-radius:8px;pointer-events:none;z-index:60;' +
                'transition:transform .3s ease-out,opacity .5s;transform:scale(1.3);opacity:1;';
            container.appendChild(ring);
            requestAnimationFrame(() => { ring.style.transform = 'scale(1)'; });
            setTimeout(() => { ring.style.opacity = '0'; setTimeout(() => ring.remove(), 500); }, 350);
        } catch (e) {}
    }

    /* ============ VÙNG QUÉT (ROI) ============ */

    /**
     * Cắt băng ngang giữa khung hình gốc của video rồi trả về ImageData.
     * KHÔNG nén xuống — pixel/vạch giữ nguyên như camera thu được.
     * rotate90 = true: xoay 90° cho trường hợp mã vạch nằm dọc.
     */
    getRoiImageData(rotate90) {
        const v = this.videoElement;
        if (!v) return null;
        const vw = v.videoWidth, vh = v.videoHeight;
        if (!vw || !vh) return null;

        const cropW = Math.max(1, Math.round(vw * this.ROI_W_RATIO));
        const cropH = Math.max(1, Math.round(vh * this.ROI_H_RATIO));
        const sx = Math.round((vw - cropW) / 2);
        const sy = Math.round((vh - cropH) / 2);

        const outW = Math.min(this.ROI_MAX_W, cropW);
        const outH = Math.max(1, Math.round(cropH * (outW / cropW)));

        if (!this.roiCanvas) {
            this.roiCanvas = document.createElement('canvas');
            this.roiCtx = this.roiCanvas.getContext('2d', { willReadFrequently: true });
        }
        const canvas = this.roiCanvas;
        const ctx = this.roiCtx;

        if (rotate90) {
            canvas.width = outH;
            canvas.height = outW;
            ctx.save();
            ctx.translate(canvas.width / 2, canvas.height / 2);
            ctx.rotate(Math.PI / 2);
            ctx.drawImage(v, sx, sy, cropW, cropH, -outW / 2, -outH / 2, outW, outH);
            ctx.restore();
        } else {
            canvas.width = outW;
            canvas.height = outH;
            ctx.drawImage(v, sx, sy, cropW, cropH, 0, 0, outW, outH);
        }
        return ctx.getImageData(0, 0, canvas.width, canvas.height);
    }

    /* ============ PIPELINE ZXING-WASM (iOS + Android fallback) ============ */

    async startWasm() {
        this.updateStatus('starting', 'Đang khởi động máy quét...');

        if (!window.ZXingWASM || typeof window.ZXingWASM.readBarcodes !== 'function') {
            throw new Error('ZXing-WASM chưa tải xong');
        }
        if (typeof window.ZXingWASM.prepareZXingModule === 'function') {
            try { await window.ZXingWASM.prepareZXingModule({ fireImmediately: true }); } catch (e) {}
        }

        const container = document.getElementById(this.options.containerId);
        if (!container) throw new Error('Không tìm thấy khung camera');

        await this.openCamera(container);

        this.isScanning = true;
        this.frameCount = 0;
        this.lastHardScanAt = 0;
        this.updateStatus('scanning', 'Đang quét...');
        this.pumpWasm();
    }

    // Alias tương thích tên cũ.
    async startIOSWasm() { return this.startWasm(); }

    pumpWasm() {
        const v = this.videoElement;
        if (!this.isScanning || !v) return;

        if (typeof v.requestVideoFrameCallback === 'function') {
            this.usingRVFC = true;
            const cb = () => {
                if (!this.isScanning) return;
                this.scanWasmFrame().finally(() => {
                    if (this.isScanning) this.loopHandle = v.requestVideoFrameCallback(cb);
                });
            };
            this.loopHandle = v.requestVideoFrameCallback(cb);
        } else {
            this.usingRVFC = false;
            const tick = () => {
                if (!this.isScanning) return;
                this.scanWasmFrame().finally(() => {
                    if (this.isScanning) this.loopHandle = setTimeout(tick, 60);
                });
            };
            tick();
        }
    }

    async scanWasmFrame() {
        if (!this.isScanning || this._frameBusy) return;
        this._frameBusy = true;
        try {
            const now = Date.now();
            this.frameCount++;
            const doHard = (now - this.lastHardScanAt > 500);

            const img = this.getRoiImageData(false);
            if (!img) return;

            // VÒNG NHANH — chỉ EAN/UPC, không tryHarder, rất nhẹ (mỗi frame).
            let results = await window.ZXingWASM.readBarcodes(img, {
                formats: this.FMT_RETAIL,
                tryHarder: false,
                tryRotate: true,
                tryInvert: false,
                tryDownscale: false,
                maxNumberOfSymbols: 1,
                binarizer: 'LocalAverage',
            });
            let hit = results && results[0];

            // VÒNG KỸ — mỗi ~0.5s: thêm Code128/Code39/ITF, bật tryHarder,
            // rồi thử bản xoay 90° cho mã nằm dọc.
            if ((!hit || !hit.text) && doHard) {
                this.lastHardScanAt = now;

                results = await window.ZXingWASM.readBarcodes(img, {
                    formats: this.FMT_FULL,
                    tryHarder: true,
                    tryRotate: true,
                    tryInvert: true,
                    tryDownscale: true,
                    maxNumberOfSymbols: 1,
                });
                hit = results && results[0];

                if (!hit || !hit.text) {
                    const rot = this.getRoiImageData(true);
                    if (rot) {
                        results = await window.ZXingWASM.readBarcodes(rot, {
                            formats: this.FMT_FULL,
                            tryHarder: true,
                            tryRotate: true,
                            maxNumberOfSymbols: 1,
                        });
                        hit = results && results[0];
                    }
                }
            }

            if (hit && hit.text) {
                this.acceptResult(String(hit.text), hit.format || hit.symbology || 'BARCODE');
            }
        } catch (e) {
            // Frame lỗi khi quét live là bình thường — giữ vòng lặp.
        } finally {
            this._frameBusy = false;
        }
    }

    /* ============ BARCODEDETECTOR NATIVE (Android) ============ */

    async startNative() {
        this.updateStatus('starting', 'Đang khởi động máy quét...');

        const formats = await BarcodeDetector.getSupportedFormats();
        if (!formats || formats.length === 0) throw new Error('BarcodeDetector không có format');
        const want = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf']
            .filter((f) => formats.includes(f));
        this.detector = new BarcodeDetector({ formats: want.length ? want : formats });

        const container = document.getElementById(this.options.containerId);
        if (!container) throw new Error('Không tìm thấy khung camera');

        await this.openCamera(container);

        this.isScanning = true;
        this.usingRVFC = false;
        this.updateStatus('scanning', 'Đang quét...');
        this.pumpNative();
    }

    pumpNative() {
        const loop = async () => {
            if (!this.isScanning) return;
            try {
                const v = this.videoElement;
                if (v && v.readyState >= 2) {
                    let codes = [];
                    // Ưu tiên vùng ROI đã cắt -> nhạy hơn quét full-frame.
                    const roi = this.getRoiImageData(false);
                    if (roi && this.roiCanvas) {
                        codes = await this.detector.detect(this.roiCanvas);
                    }
                    if (!codes || !codes.length) {
                        codes = await this.detector.detect(v);
                    }
                    if (codes && codes.length && codes[0].rawValue) {
                        this.acceptResult(codes[0].rawValue, codes[0].format || 'BARCODE');
                    }
                }
            } catch (e) {}
            if (this.isScanning) this.loopHandle = requestAnimationFrame(loop);
        };
        loop();
    }

    /* ============ LEGACY @zxing/library ============ */

    async startLegacyZXing() {
        this.updateStatus('starting', 'Đang khởi động máy quét...');
        if (typeof ZXing === 'undefined') throw new Error('ZXing library chưa tải');

        const hints = new Map();
        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [
            ZXing.BarcodeFormat.EAN_13,
            ZXing.BarcodeFormat.EAN_8,
            ZXing.BarcodeFormat.UPC_A,
            ZXing.BarcodeFormat.UPC_E,
            ZXing.BarcodeFormat.CODE_128,
            ZXing.BarcodeFormat.CODE_39,
            ZXing.BarcodeFormat.ITF,
        ]);
        hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
        hints.set(ZXing.DecodeHintType.CHARACTER_SET, 'UTF-8');

        this.codeReader = new ZXing.BrowserMultiFormatReader(hints);

        const container = document.getElementById(this.options.containerId);
        if (!container) throw new Error('Không tìm thấy khung camera');
        container.style.position = 'relative';
        container.innerHTML = '';

        const video = document.createElement('video');
        video.id = 'tgs-legacy-video';
        video.style.width = '100%';
        video.style.height = '100%';
        video.style.objectFit = 'cover';
        video.setAttribute('playsinline', 'true');
        video.setAttribute('autoplay', 'true');
        video.muted = true;
        container.appendChild(video);
        this.videoElement = video;

        this.addOverlay(container);
        this.isScanning = true;
        this.updateStatus('scanning', 'Đang quét...');

        await this.codeReader.decodeFromConstraints(
            {
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920, min: 1280 },
                    height: { ideal: 1080, min: 720 },
                },
            },
            video.id,
            (result) => {
                if (result) {
                    const text = result.getText();
                    if (text && text.length >= 3) {
                        this.acceptResult(
                            text,
                            result.getBarcodeFormat ? String(result.getBarcodeFormat()) : 'BARCODE'
                        );
                    }
                }
            }
        );

        // Lấy track để bật nét/zoom/đèn cho cả nhánh legacy.
        try {
            const s = this.videoElement.srcObject;
            if (s && s.getVideoTracks) {
                this.stream = s;
                this.track = s.getVideoTracks()[0] || null;
                this.attachTapToFocus(container);
                await this.tuneCamera();
            }
        } catch (e) {}
    }

    /* ============ KẾT QUẢ ============ */

    acceptResult(text, format) {
        if (!this.isScanning) return;

        const code = String(text).replace(/[\u0000-\u001f\u007f]/g, '').trim();
        if (code.length < 3) return;

        // Chặn bắn lặp cùng một mã trong 1.5s (loop / máy quét dễ ra 2-3 nhịp).
        const now = Date.now();
        if (code === this.lastHit.code && now - this.lastHit.at < 1500) return;
        this.lastHit = { code, at: now };

        this.feedbackHit();

        // Dừng vòng quét ngay; stream do chỗ gọi đóng modal dọn tiếp.
        this.isScanning = false;
        this._stopLoopOnly();

        try { this.options.onSuccess({ text: code, format }); } catch (e) {}
    }

    feedbackHit() {
        try { if (navigator.vibrate) navigator.vibrate(60); } catch (e) {}
        try {
            if (!this.audioCtx) {
                const AC = window.AudioContext || window.webkitAudioContext;
                if (AC) this.audioCtx = new AC();
            }
            if (this.audioCtx) {
                const o = this.audioCtx.createOscillator();
                const g = this.audioCtx.createGain();
                o.type = 'square';
                o.frequency.value = 2200;
                g.gain.value = 0.08;
                o.connect(g);
                g.connect(this.audioCtx.destination);
                o.start();
                o.stop(this.audioCtx.currentTime + 0.08);
            }
        } catch (e) {}
        this.flashEffect();
    }

    /* ============ OVERLAY ============ */

    addOverlay(container) {
        const overlay = document.createElement('div');
        overlay.style.cssText = 'position:absolute;inset:0;pointer-events:none;z-index:40;';
        overlay.innerHTML =
            '<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);' +
            'width:82%;height:34%;border:2px solid #00e5ff;border-radius:10px;' +
            'box-shadow:0 0 0 9999px rgba(0,0,0,.45);"></div>' +
            '<div style="position:absolute;left:0;right:0;top:calc(50% - 17% - 22px);text-align:center;' +
            'color:#fff;font-size:12px;text-shadow:0 1px 2px #000;">' +
            'Đưa mã vạch vào khung • chạm màn hình để lấy nét</div>' +
            '<div style="position:absolute;bottom:16px;left:0;width:100%;display:flex;justify-content:center;' +
            'gap:10px;pointer-events:auto;">' +
            '<button type="button" id="tgs-scan-torch" style="display:none;width:46px;height:46px;border:none;' +
            'border-radius:50%;background:rgba(255,255,255,.92);align-items:center;justify-content:center;' +
            'font-size:20px;opacity:.55;">🔦</button>' +
            '<button type="button" id="tgs-scan-photo" style="border:none;border-radius:24px;padding:10px 18px;' +
            'font-size:15px;background:#00b8d4;color:#fff;box-shadow:0 3px 10px rgba(0,0,0,.3);">📸 Chụp để quét</button>' +
            '<button type="button" id="tgs-scan-restart" style="width:46px;height:46px;border:none;border-radius:50%;' +
            'background:rgba(255,255,255,.92);font-size:18px;">🔄</button>' +
            '<input type="file" id="tgs-scan-file" accept="image/*" capture="environment" style="display:none;">' +
            '</div>';
        container.appendChild(overlay);

        const torchBtn = overlay.querySelector('#tgs-scan-torch');
        const photoBtn = overlay.querySelector('#tgs-scan-photo');
        const restartBtn = overlay.querySelector('#tgs-scan-restart');
        const fileInput = overlay.querySelector('#tgs-scan-file');
        this._overlayEls = { overlay, torchBtn, photoBtn, restartBtn, fileInput };

        if (torchBtn) {
            torchBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.setTorch(!this.torchOn);
            });
        }
        if (photoBtn && fileInput) {
            photoBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                fileInput.click();
            });
            fileInput.addEventListener('change', async (e) => {
                if (e.target.files && e.target.files[0]) {
                    this.updateStatus('starting', 'Đang đọc ảnh...');
                    await this.scanStaticImage(e.target.files[0]);
                    e.target.value = '';
                }
            });
        }
        if (restartBtn) {
            restartBtn.addEventListener('click', async (e) => {
                e.stopPropagation();
                this.updateStatus('starting', 'Đang lấy nét lại...');
                this.stop();
                setTimeout(() => this.start(), 400);
            });
        }
    }

    flashEffect() {
        const container = document.getElementById(this.options.containerId);
        if (!container) return;
        const flash = document.createElement('div');
        flash.style.cssText =
            'position:absolute;inset:0;background:#fff;opacity:.8;transition:opacity .25s;' +
            'z-index:80;pointer-events:none;';
        container.appendChild(flash);
        setTimeout(() => {
            flash.style.opacity = '0';
            setTimeout(() => flash.remove(), 250);
        }, 40);
    }

    /* ============ ẢNH TĨNH (nút 📸) ============ */

    async scanStaticImage(file) {
        try {
            let text = null;
            let fmt = 'BARCODE';

            if (window.ZXingWASM && typeof window.ZXingWASM.readBarcodes === 'function') {
                const bmp = await createImageBitmap(file);
                const scale = Math.min(1, 1920 / bmp.width);
                const c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(bmp.width * scale));
                c.height = Math.max(1, Math.round(bmp.height * scale));
                const ctx = c.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(bmp, 0, 0, c.width, c.height);
                const res = await window.ZXingWASM.readBarcodes(
                    ctx.getImageData(0, 0, c.width, c.height),
                    {
                        formats: this.FMT_FULL,
                        tryHarder: true,
                        tryRotate: true,
                        tryInvert: true,
                        tryDownscale: true,
                        maxNumberOfSymbols: 1,
                    }
                );
                if (res && res[0] && res[0].text) {
                    text = res[0].text;
                    fmt = res[0].format || fmt;
                }
            }

            if (!text && typeof ZXing !== 'undefined') {
                const hints = new Map();
                hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
                const reader = new ZXing.BrowserMultiFormatReader(hints);
                const url = URL.createObjectURL(file);
                try {
                    const r = await reader.decodeFromImageUrl(url);
                    if (r) {
                        text = r.getText();
                        fmt = r.getBarcodeFormat ? String(r.getBarcodeFormat()) : fmt;
                    }
                } finally {
                    URL.revokeObjectURL(url);
                }
            }

            if (text) {
                this.acceptResult(text, fmt);
            } else {
                this.updateStatus('error', 'Không đọc được mã trong ảnh');
                setTimeout(() => this.updateStatus('scanning', 'Đang quét...'), 2500);
            }
        } catch (e) {
            this.updateStatus('error', 'Không đọc được mã trong ảnh');
            setTimeout(() => this.updateStatus('scanning', 'Đang quét...'), 2500);
        }
    }

    /* ============ DỪNG ============ */

    _stopLoopOnly() {
        if (this.loopHandle != null) {
            if (this.usingRVFC && this.videoElement && this.videoElement.cancelVideoFrameCallback) {
                try { this.videoElement.cancelVideoFrameCallback(this.loopHandle); } catch (e) {}
            } else {
                clearTimeout(this.loopHandle);
                try { cancelAnimationFrame(this.loopHandle); } catch (e) {}
            }
            this.loopHandle = null;
        }
        this._frameBusy = false;
    }

    stop() {
        this.isScanning = false;
        this._stopLoopOnly();

        if (this.torchOn) {
            this.setTorch(false);
        }

        if (this._tapHandler) {
            try { this._tapHandler.el.removeEventListener('click', this._tapHandler.fn); } catch (e) {}
            this._tapHandler = null;
        }

        if (this.codeReader) {
            try { this.codeReader.reset(); } catch (e) {}
            this.codeReader = null;
        }

        if (this.stream) {
            try { this.stream.getTracks().forEach((t) => t.stop()); } catch (e) {}
            this.stream = null;
        }
        this.track = null;
        this.detector = null;

        if (this.audioCtx && this.audioCtx.state !== 'closed') {
            try { this.audioCtx.close(); } catch (e) {}
            this.audioCtx = null;
        }

        this.updateStatus('stopped', 'Đã tắt camera');
    }
};
