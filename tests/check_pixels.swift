import Foundation
import CoreGraphics
import ImageIO

// Verifie pixel par pixel que le rendu correspond a la sequence de modules attendue.
// Auto-aligne sur les premiers/derniers pixels noirs (les marges blanches sont ignorees).
// Usage: swift check_pixels.swift <png> <expected_bits_file>
let args = CommandLine.arguments
guard args.count >= 3 else { print("usage: check_pixels <png> <bits>"); exit(1) }

let url = URL(fileURLWithPath: args[1])
guard let src = CGImageSourceCreateWithURL(url as CFURL, nil),
      let img = CGImageSourceCreateImageAtIndex(src, 0, nil) else {
    print("ERREUR lecture image")
    exit(1)
}

let w = img.width
let h = img.height
let cs = CGColorSpace(name: CGColorSpace.sRGB)!
let ctx = CGContext(data: nil, width: w, height: h, bitsPerComponent: 8, bytesPerRow: w * 4,
                    space: cs, bitmapInfo: CGImageAlphaInfo.premultipliedLast.rawValue)!
ctx.draw(img, in: CGRect(x: 0, y: 0, width: w, height: h))
let data = ctx.data!.bindMemory(to: UInt8.self, capacity: w * h * 4)

func isDark(_ x: Int, _ y: Int) -> Bool {
    let i = (y * w + x) * 4
    return data[i] < 128 && data[i + 1] < 128 && data[i + 2] < 128
}

// localise la bande verticale des barres (zone avec des pixels noirs)
var bandTop = -1
var bandBottom = -1
outer: for y in 0..<h {
    for x in stride(from: 0, to: w, by: 3) {
        if isDark(x, y) {
            if bandTop < 0 { bandTop = y }
            bandBottom = y
            continue outer
        }
    }
}
guard bandTop >= 0 else { print("AUCUNE BARRE TROUVEE"); exit(1) }
let midY = (bandTop + bandBottom) / 2

// premiers et derniers pixels noirs sur la ligne
var firstX = -1
var lastX = -1
for x in 0..<w {
    if isDark(x, midY) {
        if firstX < 0 { firstX = x }
        lastX = x
    }
}
guard firstX >= 0 else { print("AUCUNE BARRE SUR LA LIGNE"); exit(1) }

let bits = try String(contentsOfFile: args[2], encoding: .utf8).trimmingCharacters(in: .whitespacesAndNewlines)
// contenu sans les zeros de quiet zone
var start = bits.startIndex
var end = bits.endIndex
while start < end && bits[start] == "0" { start = bits.index(after: start) }
while end > start && bits[bits.index(before: end)] == "0" { end = bits.index(before: end) }
let content = String(bits[start..<end])
let contentModules = content.count

let pxPerModule = Double(lastX - firstX + 1) / Double(contentModules)

print("image \(w)x\(h), bande y=\(bandTop)..\(bandBottom), ligne y=\(midY), contenu x=\(firstX)..\(lastX)")
print("px/module: \(String(format: "%.2f", pxPerModule))")

// reconstruit la sequence a partir de firstX
var decoded = ""
var maxErr = 0.0
var curDark = true
var runStart = firstX
var x = firstX
while x <= w {
    let d = x < w && isDark(x, midY)
    if x > firstX && d != curDark {
        let mod = Double(x - runStart) / pxPerModule
        let m = mod.rounded()
        var err = mod - m
        if err < 0 { err = -err }
        if err > maxErr { maxErr = err }
        if err > 0.4 { print("run deroute: x=\(runStart)..\(x) = \(String(format: "%.2f", mod)) modules") }
        decoded += String(repeating: curDark ? "1" : "0", count: Int(m))
        curDark = d
        runStart = x
    }
    x += 1
}
// retire les zeros terminaux (quiet zone rendue)
while decoded.hasSuffix("0") { decoded.removeLast() }

print("ecart max run/module: \(String(format: "%.2f", maxErr))")
if decoded == content {
    print("RENDU PIXEL-EXACT : la sequence rendue = sequence attendue")
} else {
    print("RENDU DIFFERENT")
    print("attendu (\(contentModules)): \(content)")
    print("rendu   (\(decoded.count)): \(decoded)")
    if decoded.count != content.count { print("longueurs differentes") }
}
