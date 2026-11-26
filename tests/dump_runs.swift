import Foundation
import CoreGraphics
import ImageIO

// Extrait les largeurs de runs (px) sur une ligne de l'image
// Usage: swift dump_runs.swift <png> <out_txt>
let args = CommandLine.arguments
guard args.count >= 3 else { print("usage: dump_runs <png> <out>"); exit(1) }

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

// trouve la ligne avec le plus de transitions (centre des barres)
var bestY = -1
var bestTrans = -1
for y in stride(from: 0, to: h, by: 2) {
    var t = 0
    var prev = isDark(0, y)
    for x in stride(from: 1, to: w, by: 1) {
        let d = isDark(x, y)
        if d != prev { t += 1; prev = d }
    }
    if t > bestTrans { bestTrans = t; bestY = y }
}

var runs: [(dark: Bool, len: Int)] = []
if bestY >= 0 {
    var curDark = isDark(0, bestY)
    var len = 1
    for x in 1..<w {
        let d = isDark(x, bestY)
        if d == curDark { len += 1 }
        else { runs.append((curDark, len)); curDark = d; len = 1 }
    }
    runs.append((curDark, len))
}

var out = "y=\(bestY)\n"
for r in runs {
    out += "\(r.dark ? 1 : 0) \(r.len)\n"
}
try! out.write(toFile: args[2], atomically: true, encoding: .utf8)
print("runs: \(runs.count) sur y=\(bestY)")
