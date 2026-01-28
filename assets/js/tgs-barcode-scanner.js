/**
 * TGS Barcode Scanner - Hybrid Engine
 * 
 * Strategy:
 * 1. Android: Use Native BarcodeDetector API (Proven to work best/fastest)
 * 2. iOS/Other: Use ZXing Library (Better than Quagga fallback, and avoids Native API focus issues on some iOS versions)
 */

class TGSBarcodeScanner {
    constructor(options = {}) {
        this.options = {
            containerId: options.containerId || 'barcode-scanner',
            onSuccess: options.onSuccess || ((code) => console.log('Scanned:', code)),
            onError: options.onError || ((err) => console.error(err)),
            onStatusChange: options.onStatusChange || (() => {})
        };

        this.codeReader = null; // ZXing Reader
        this.detector = null;   // Native Detector
        this.videoElement = null;
        this.stream = null;
        this.isScanning = false;
        this.scanInterval = null;
    }

    updateStatus(status, message) {
        if (this.options.onStatusChange) {
            this.options.onStatusChange(status, message);
        }
    }

    // Debug output to #barcode-error-msg for mobile testing
    debugLog(msg) {
        const el = document.getElementById('barcode-error-msg');
        if (el) {
            el.innerHTML = msg;
            el.style.display = 'block';
        }
        console.log('[Scanner Debug]', msg);
    }

    async start() {
        if (this.isScanning) return;

        const hasNative = 'BarcodeDetector' in window;
        const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);

        // STRATEGY SELECTION
        // Prioritize Native API on ALL devices that support it (Android Chrome, iOS 16.4+, Edge, etc.)
        // iOS 18.x has excellent Native support - use it!
        this.debugLog(`hasNative: ${hasNative}, isIOS: ${isIOS}`);
        
        if (hasNative) {
            this.debugLog(`Strategy: Native (${isIOS ? 'iOS' : 'Android'})`);
            await this.startNative();
        } else {
            // Fallback to ZXing only if Native not available
            this.debugLog("Strategy: ZXing Fallback");
            await this.startZXing();
        }
    }

    // =========================================================================
    // STRATEGY 1: NATIVE BARCODE DETECTOR (Best for Android AND iOS 16.4+)
    // =========================================================================
    async startNative() {
        const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent);
        this.updateStatus('starting', 'Đang khởi động Native Scanner (' + (isIOS ? 'iOS' : 'Android') + ')...');
        
        try {
            const formats = await BarcodeDetector.getSupportedFormats();
            this.debugLog(`Formats: ${formats.join(', ')}`);
            
            if (formats.length === 0) throw new Error('Native detector supported but no formats available');
            
            // Check if EAN_13 is supported
            const hasEan13 = formats.some(f => f.toLowerCase().includes('ean') || f.toLowerCase().includes('13'));
            this.debugLog(`Has EAN-13: ${hasEan13}`);
            
            this.detector = new BarcodeDetector({ formats: ['ean_13', 'code_128', 'code_39'] });

            const container = document.getElementById(this.options.containerId);
            container.innerHTML = '';
            
            this.videoElement = document.createElement('video');
            this.videoElement.style.width = '100%';
            this.videoElement.style.height = '100%';
            this.videoElement.style.objectFit = 'cover';
            this.videoElement.autoplay = true;
            this.videoElement.muted = true;
            this.videoElement.playsInline = true;
            this.videoElement.setAttribute('playsinline', 'true'); // Extra for iOS
            container.appendChild(this.videoElement);
            
            this.addScanOverlay(container);

            this.updateStatus('starting', 'Đang mở camera...');

            // Camera constraints - optimized for both iOS and Android
            const constraints = {
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: isIOS ? 1280 : 1920 }, // Lower res for iOS (battery/heat)
                    height: { ideal: isIOS ? 720 : 1080 }
                }
            };

            this.stream = await navigator.mediaDevices.getUserMedia(constraints);
            this.videoElement.srcObject = this.stream;
            
            // Wait for video play
            await this.videoElement.play();

            this.isScanning = true;
            this.updateStatus('scanning', 'Đang quét (Native)...');

            this.scanNativeLoop();

        } catch (err) {
            console.error(err);
            // Fallback to ZXing if Native fails
            console.log("Native failed, falling back to ZXing...");
            await this.startZXing(); 
        }
    }

    async scanNativeLoop() {
        if (!this.isScanning) return;

        try {
            if (this.videoElement.readyState === 4) {
                const barcodes = await this.detector.detect(this.videoElement);
                if (barcodes.length > 0) {
                    const rawValue = barcodes[0].rawValue;
                    // EAN-13 check
                    if (rawValue.length === 13) {
                         this.handleSuccess(rawValue, barcodes[0].format);
                    }
                }
            }
        } catch (e) {
            // Ignore frame errors
        }

        if (this.isScanning) {
            requestAnimationFrame(() => this.scanNativeLoop());
        }
    }

    // =========================================================================
    // STRATEGY 2: ZXING (Best for iOS)
    // =========================================================================
    async startZXing() {
        this.updateStatus('starting', 'Đang khởi động ZXing Engine...');

        try {
            if (typeof ZXing === 'undefined') {
                throw new Error('ZXing library not loaded');
            }

            const hints = new Map();
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.EAN_13]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);

            this.codeReader = new ZXing.BrowserMultiFormatReader(hints);
            
            const container = document.getElementById(this.options.containerId);
            container.innerHTML = '';
            
            const videoId = 'tgs-zxing-video';
            const video = document.createElement('video');
            video.id = videoId;
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            container.appendChild(video);
            
            this.addScanOverlay(container);

            const videoInputDevices = await this.codeReader.listVideoInputDevices();
            // Select back camera logic
            let selectedDeviceId = videoInputDevices[0].deviceId;
             const backCamera = videoInputDevices.find(device => 
                device.label.toLowerCase().includes('back') || 
                device.label.toLowerCase().includes('sau') ||
                device.label.toLowerCase().includes('environment')
            );
            if (backCamera) selectedDeviceId = backCamera.deviceId;
            else if (videoInputDevices.length > 1) selectedDeviceId = videoInputDevices[videoInputDevices.length - 1].deviceId;

            this.isScanning = true;
            this.updateStatus('starting', 'Đang mở camera (ZXing)...');

             await this.codeReader.decodeFromVideoDevice(
                selectedDeviceId, 
                videoId, 
                (result, err) => {
                    if (result) {
                        const text = result.getText();
                        if (text.length === 13) {
                            this.handleSuccess(text, 'EAN_13');
                        }
                    }
                }
            );
             
             this.updateStatus('scanning', 'Đang quét (ZXing)...');

        } catch (err) {
            this.updateStatus('error', err.message);
            this.options.onError(err.message);
            this.isScanning = false;
        }
    }

    handleSuccess(text, format) {
        if (!this.isScanning) return;
        this.flashEffect();
        // Optional: Stop scanning after success? or Keep scanning?
        // Usually for POS, continuous scanning with debounce is good.
        // But logic here just fires callback.
        this.options.onSuccess({ text, format });
    }

    stop() {
        this.isScanning = false;
        
        // Stop Native
        if (this.stream) {
            this.stream.getTracks().forEach(track => track.stop());
            this.stream = null;
        }

        // Stop ZXing
        if (this.codeReader) {
            this.codeReader.reset();
            this.codeReader = null;
        }

        this.updateStatus('stopped', 'Đã tắt camera');
    }

    addScanOverlay(container) {
         const overlay = document.createElement('div');
        overlay.style.position = 'absolute';
        overlay.style.top = '0';
        overlay.style.left = '0';
        overlay.style.width = '100%';
        overlay.style.height = '100%';
        overlay.style.pointerEvents = 'none'; 
        overlay.innerHTML = `
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                        width: 80%; height: 30%; border: 2px solid #00ff00; box-shadow: 0 0 20px rgba(0,255,0,0.5);">
            </div>
            <div style="position: absolute; bottom: 20px; left: 0; width: 100%; text-align: center; pointer-events: auto;">
                <button id="btn-snapshot-scan" class="btn btn-primary" style="padding: 10px 20px; font-size: 16px; border-radius: 30px; box-shadow: 0 4px 10px rgba(0,0,0,0.3);">
                    📸 Chụp ảnh (Nét hơn)
                </button>
                <input type="file" id="snapshot-input" accept="image/*" capture="environment" style="display: none;">
            </div>
        `;
        container.appendChild(overlay);

        // Bind Snapshot Events
        const btn = document.getElementById('btn-snapshot-scan');
        const input = document.getElementById('snapshot-input');
        
        if (btn && input) {
            btn.addEventListener('click', () => {
                input.click();
            });

            input.addEventListener('change', async (e) => {
                if (e.target.files && e.target.files.length > 0) {
                    const file = e.target.files[0];
                    this.updateStatus('analyzing', 'Đang xử lý ảnh...');
                    await this.scanStaticImage(file);
                    // Reset input so we can select same file again if needed
                    input.value = '';
                }
            });
        }
    }

    async scanStaticImage(file) {
        try {
            if (typeof ZXing === 'undefined') throw new Error('ZXing not loaded');
            
            // Log for debug
            this.debugLog(`Processing image: ${file.size} bytes`);

            const reader = new ZXing.BrowserMultiFormatReader();
            
            // Convert file to URL
            const imageUrl = URL.createObjectURL(file);
            
            // Decode
            const result = await reader.decodeFromImageUrl(imageUrl);
            
            URL.revokeObjectURL(imageUrl); // Cleanup

            if (result) {
                this.debugLog(`Snapshot decoded: ${result.getText()}`);
                this.handleSuccess(result.getText(), result.getBarcodeFormat());
            }

        } catch (err) {
            console.error(err);
            this.debugLog(`Lỗi xử lý ảnh: ${err.message || err}`);
            this.updateStatus('error', 'Không tìm thấy mã vạch trong ảnh');
            // Resume live scan status after a moment
            setTimeout(() => this.updateStatus('scanning', 'Đang quét...'), 2000);
        }
    }

    flashEffect() {
        const container = document.getElementById(this.options.containerId);
        if (container) {
            const flash = document.createElement('div');
            flash.style.position = 'absolute';
            flash.style.top = '0';
            flash.style.left = '0';
            flash.style.width = '100%';
            flash.style.height = '100%';
            flash.style.backgroundColor = 'white';
            flash.style.opacity = '0.8';
            flash.style.transition = 'opacity 0.2s';
            container.appendChild(flash);
            setTimeout(() => { flash.style.opacity = '0'; setTimeout(() => flash.remove(), 200); }, 50);
        }
    }
}
