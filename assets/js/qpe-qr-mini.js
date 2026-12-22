/**
 * Minimal Standards-Compliant QR Code SVG Generator (ISO/IEC 18004, Byte Mode, ECC-L, Versions 1-10)
 * Zero external CDN dependencies — works 100% offline & in print/PDF views.
 */
(function (global) {
    'use strict';

    if (global.QPEQrMini && typeof global.QPEQrMini.renderSvg === 'function') {
        return;
    }

    var EXP = new Array(512);
    var LOG = new Array(256);
    (function initGF() {
        var x = 1;
        for (var i = 0; i < 255; i++) {
            EXP[i] = x;
            LOG[x] = i;
            x = (x << 1) ^ (x & 128 ? 0x11d : 0);
        }
        for (var j = 255; j < 512; j++) EXP[j] = EXP[j - 255];
    })();

    function gfMul(a, b) {
        return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]];
    }

    function rsGenPoly(deg) {
        var poly = [1];
        for (var i = 0; i < deg; i++) {
            var next = new Array(poly.length + 1);
            for (var k = 0; k < next.length; k++) next[k] = 0;
            for (var j = 0; j < poly.length; j++) {
                next[j] ^= poly[j];
                next[j + 1] ^= gfMul(poly[j], EXP[i]);
            }
            poly = next;
        }
        return poly;
    }

    function rsRemainder(data, ecLen) {
        var gen = rsGenPoly(ecLen);
        var rem = data.slice();
        for (var z = 0; z < ecLen; z++) rem.push(0);
        for (var i = 0; i < data.length; i++) {
            var coef = rem[i];
            if (coef !== 0) {
                for (var j = 0; j < gen.length; j++) {
                    rem[i + j] ^= gfMul(gen[j], coef);
                }
            }
        }
        return rem.slice(data.length);
    }

    // Version table for ECC-L: [totalDataCodewords, ecPerBlock, numBlocksGroup1, dataPerBlockG1, numBlocksGroup2, dataPerBlockG2, alignCoords]
    var VERSIONS = {
        1:  [19,  7,  1, 19, 0, 0, []],
        2:  [34,  10, 1, 34, 0, 0, [6, 18]],
        3:  [55,  15, 1, 55, 0, 0, [6, 22]],
        4:  [80,  20, 1, 80, 0, 0, [6, 26]],
        5:  [108, 26, 1, 108, 0, 0, [6, 30]],
        6:  [136, 18, 2, 68, 0, 0, [6, 34]],
        7:  [156, 20, 2, 78, 0, 0, [6, 22, 38]],
        8:  [194, 24, 2, 97, 0, 0, [6, 24, 42]],
        9:  [232, 30, 2, 116, 0, 0, [6, 26, 46]],
        10: [274, 18, 2, 68, 2, 69, [6, 28, 50]]
    };

    var FORMAT_BITS_L_M0 = 0x77c4;

    var VERSION_BITS = {
        7:  0x07c94,
        8:  0x085bc,
        9:  0x09a99,
        10: 0x0a4d3
    };

    function toUtf8Bytes(str) {
        var bytes = [];
        for (var i = 0; i < str.length; i++) {
            var c = str.charCodeAt(i);
            if (c < 0x80) {
                bytes.push(c);
            } else if (c < 0x800) {
                bytes.push(0xc0 | (c >> 6), 0x80 | (c & 0x3f));
            } else {
                bytes.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
            }
        }
        return bytes;
    }

    function encodeQR(text) {
        var bytes = toUtf8Bytes(String(text || ''));
        if (bytes.length > 268) bytes = bytes.slice(0, 268);

        var ver = 1;
        for (var v = 1; v <= 10; v++) {
            var cap = VERSIONS[v][0] - (v >= 10 ? 3 : 2);
            if (bytes.length <= cap) {
                ver = v;
                break;
            }
            ver = v;
        }

        var spec = VERSIONS[ver];
        var totalData = spec[0];
        var ecLen = spec[1];
        var g1Blocks = spec[2];
        var g1Data = spec[3];
        var g2Blocks = spec[4];
        var g2Data = spec[5];
        var align = spec[6];

        var bits = [];
        function pushBits(val, len) {
            for (var b = len - 1; b >= 0; b--) bits.push((val >> b) & 1);
        }
        pushBits(4, 4);
        pushBits(bytes.length, ver >= 10 ? 16 : 8);
        for (var i = 0; i < bytes.length; i++) pushBits(bytes[i], 8);
        for (var t = 0; t < 4 && bits.length < totalData * 8; t++) bits.push(0);
        while (bits.length % 8 !== 0) bits.push(0);

        var codewords = [];
        for (var k = 0; k < bits.length; k += 8) {
            var byteVal = 0;
            for (var bit = 0; bit < 8; bit++) byteVal = (byteVal << 1) | bits[k + bit];
            codewords.push(byteVal);
        }
        var padBytes = [0xec, 0x11];
        var pIdx = 0;
        while (codewords.length < totalData) {
            codewords.push(padBytes[pIdx & 1]);
            pIdx++;
        }

        var dataBlocks = [];
        var ecBlocks = [];
        var offset = 0;
        for (var b1 = 0; b1 < g1Blocks; b1++) {
            var blk1 = codewords.slice(offset, offset + g1Data);
            offset += g1Data;
            dataBlocks.push(blk1);
            ecBlocks.push(rsRemainder(blk1, ecLen));
        }
        for (var b2 = 0; b2 < g2Blocks; b2++) {
            var blk2 = codewords.slice(offset, offset + g2Data);
            offset += g2Data;
            dataBlocks.push(blk2);
            ecBlocks.push(rsRemainder(blk2, ecLen));
        }

        var finalBits = [];
        var maxDataLen = Math.max(g1Data, g2Data);
        for (var di = 0; di < maxDataLen; di++) {
            for (var bi = 0; bi < dataBlocks.length; bi++) {
                if (di < dataBlocks[bi].length) {
                    var cw = dataBlocks[bi][di];
                    for (var sb = 7; sb >= 0; sb--) finalBits.push((cw >> sb) & 1);
                }
            }
        }
        for (var ei = 0; ei < ecLen; ei++) {
            for (var eb = 0; eb < ecBlocks.length; eb++) {
                var ecw = ecBlocks[eb][ei];
                for (var sbe = 7; sbe >= 0; sbe--) finalBits.push((ecw >> sbe) & 1);
            }
        }

        var size = ver * 4 + 17;
        var mat = [];
        var isFunc = [];
        for (var r = 0; r < size; r++) {
            mat.push(new Array(size).fill(0));
            isFunc.push(new Array(size).fill(false));
        }

        function setMod(row, col, val, func) {
            if (row < 0 || col < 0 || row >= size || col >= size) return;
            mat[row][col] = val ? 1 : 0;
            if (func) isFunc[row][col] = true;
        }

        function drawFinder(top, left) {
            for (var dr = -1; dr <= 7; dr++) {
                for (var dc = -1; dc <= 7; dc++) {
                    var rr = top + dr;
                    var cc = left + dc;
                    if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
                    var dark = (dr >= 0 && dr <= 6 && (dc === 0 || dc === 6)) ||
                               (dc >= 0 && dc <= 6 && (dr === 0 || dr === 6)) ||
                               (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4);
                    setMod(rr, cc, dark, true);
                }
            }
        }

        drawFinder(0, 0);
        drawFinder(0, size - 7);
        drawFinder(size - 7, 0);

        for (var tp = 8; tp < size - 8; tp++) {
            setMod(6, tp, tp % 2 === 0, true);
            setMod(tp, 6, tp % 2 === 0, true);
        }

        for (var ai = 0; ai < align.length; ai++) {
            for (var aj = 0; aj < align.length; aj++) {
                var ar = align[ai];
                var ac = align[aj];
                if (isFunc[ar][ac]) continue;
                for (var adr = -2; adr <= 2; adr++) {
                    for (var adc = -2; adc <= 2; adc++) {
                        var adark = Math.max(Math.abs(adr), Math.abs(adc)) !== 1;
                        setMod(ar + adr, ac + adc, adark, true);
                    }
                }
            }
        }

        for (var fi = 0; fi <= 8; fi++) {
            if (fi !== 6) {
                isFunc[8][fi] = true;
                isFunc[fi][8] = true;
            }
        }
        for (var fi2 = 0; fi2 < 8; fi2++) {
            isFunc[8][size - 1 - fi2] = true;
            isFunc[size - 1 - fi2][8] = true;
        }
        setMod(size - 8, 8, 1, true);

        if (ver >= 7 && VERSION_BITS[ver]) {
            var vbits = VERSION_BITS[ver];
            for (var vi = 0; vi < 18; vi++) {
                var vbit = (vbits >> vi) & 1;
                var vr = Math.floor(vi / 3);
                var vc = size - 11 + (vi % 3);
                setMod(vr, vc, vbit, true);
                setMod(vc, vr, vbit, true);
            }
        }

        var bitPtr = 0;
        var upward = true;
        for (var col = size - 1; col >= 1; col -= 2) {
            if (col === 6) col--;
            for (var step = 0; step < size; step++) {
                var row = upward ? (size - 1 - step) : step;
                for (var dx = 0; dx < 2; dx++) {
                    var c = col - dx;
                    if (!isFunc[row][c]) {
                        var bitVal = bitPtr < finalBits.length ? finalBits[bitPtr++] : 0;
                        if ((row + c) % 2 === 0) bitVal ^= 1;
                        mat[row][c] = bitVal;
                    }
                }
            }
            upward = !upward;
        }

        for (var f = 0; f < 15; f++) {
            var fb = (FORMAT_BITS_L_M0 >> f) & 1;
            if (f < 6) mat[f][8] = fb;
            else if (f < 8) mat[f + 1][8] = fb;
            else mat[size - 15 + f][8] = fb;

            if (f < 8) mat[8][size - 1 - f] = fb;
            else if (f < 9) mat[8][15 - f] = fb;
            else mat[8][14 - f] = fb;
        }

        return { size: size, matrix: mat };
    }

    function renderSvg(text, px) {
        var qr = encodeQR(text);
        var s = qr.size;
        var quiet = 2;
        var dim = s + quiet * 2;
        var sizePx = px || 56;
        var paths = [];
        for (var r = 0; r < s; r++) {
            for (var c = 0; c < s; c++) {
                if (qr.matrix[r][c]) {
                    paths.push('M' + (c + quiet) + ',' + (r + quiet) + 'h1v1h-1z');
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' + sizePx + '" height="' + sizePx + '" viewBox="0 0 ' + dim + ' ' + dim + '" shape-rendering="crispEdges">' +
            '<rect width="' + dim + '" height="' + dim + '" fill="#fff"/>' +
            '<path d="' + paths.join('') + '" fill="#0f172a"/></svg>';
    }

    global.QPEQrMini = { renderSvg: renderSvg, utf8Length: function (s) { return toUtf8Bytes(String(s || '')).length; } };
})(window);
