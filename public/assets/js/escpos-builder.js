/**
 * Simple ESC/POS Builder for RawBT
 * Handles basic command generation and Base64 encoding.
 */
class EscPosBuilder {
    constructor() {
        this.buffer = [];
    }

    // Initialize printer
    init() {
        this.buffer.push(0x1B, 0x40); // ESC @
        return this;
    }

    // Align: 'left', 'center', 'right'
    align(align) {
        let n = 0;
        if (align === 'center') n = 1;
        if (align === 'right') n = 2;
        this.buffer.push(0x1B, 0x61, n); // ESC a n
        return this;
    }

    // Font selection (A or B)
    font(type) {
        let n = 0;
        if (type === 'B' || type === 1) n = 1;
        this.buffer.push(0x1B, 0x4D, n); // ESC M n
        return this;
    }

    // Text with encoding
    text(str) {
        if (!str) return this;
        // Simple ASCII conversion for now. 
        // For proper UTF-8 support in thermal printers, we usually need specific Codepages.
        // But most generic printers handle standard ASCII + some extended fine.
        for (let i = 0; i < str.length; i++) {
            this.buffer.push(str.charCodeAt(i));
        }
        return this;
    }

    // Text literal with newline
    textLine(str) {
        this.text(str);
        this.feed(1);
        return this;
    }

    // Feed n lines
    feed(n = 1) {
        for (let i = 0; i < n; i++) {
            this.buffer.push(0x0A); // LF
        }
        return this;
    }

    // Set text size (1-8)
    size(width, height) {
        // ESC ! n (Select print mode) or GS ! n (Select character size)
        // GS ! n is better: n = (height-1)*8 + (width-1)
        // input 1-8, map to 0-7
        let w = (width || 1) - 1;
        let h = (height || 1) - 1;
        let n = (w << 4) | h;
        this.buffer.push(0x1D, 0x21, n); // GS ! n
        return this;
    }

    // Bold text
    bold(enable) {
        this.buffer.push(0x1B, 0x45, enable ? 1 : 0); // ESC E n
        return this;
    }

    // Double Strike (Thicker)
    doubleStrike(enable) {
        this.buffer.push(0x1B, 0x47, enable ? 1 : 0); // ESC G n
        return this;
    }

    // Underline
    underline(enable) {
        this.buffer.push(0x1B, 0x2D, enable ? 1 : 0); // ESC - n
        return this; // 45 is 'E', 2D is '-'
    }

    // Draw a separator line (approx 32 chars for 58mm default, or 48 for 80mm)
    line(char = '-', length = 32) {
        let str = char.repeat(length);
        this.textLine(str);
        return this;
    }

    // Cut paper
    cut() {
        this.buffer.push(0x1D, 0x56, 66, 0); // GS V m n
        return this;
    }

    // Get Raw Bytes
    getBytes() {
        return new Uint8Array(this.buffer);
    }

    // Get Base64 for RawBT
    getBase64() {
        let binary = '';
        let bytes = this.getBytes();
        let len = bytes.byteLength;
        for (let i = 0; i < len; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return window.btoa(binary);
    }

    // Open in RawBT
    print() {
        let base64 = this.getBase64();
        let url = 'rawbt:base64,' + base64;
        window.location.href = url;
    }
}
