import Foundation
import CoreGraphics
import ImageIO
import Vision

// Crop serre autour du contenu sombre (marge 60px) puis scan Vision
let dir = CommandLine.arguments.count > 1 ? CommandLine.arguments[1] : "."
let fm = FileManager.default
guard let files = try? fm.contentsOfDirectory(atPath: dir).filter({ $0.hasPrefix("shot_prod_") && $0.hasSuffix(".png") }).sorted() else {
    print("ERREUR lecture dossier")
    exit(1)
}

for f in files {
    let url = URL(fileURLWithPath: dir).appendingPathComponent(f)
    guard let src = CGImageSourceCreateWithURL(url as CFURL, nil),
          let img = CGImageSourceCreateImageAtIndex(src, 0, nil) else {
        print("\(f)\tERREUR lecture")
        continue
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

    var minX = w, maxX = -1, minY = h, maxY = -1
    var y = 0
    while y < h {
        var x = 0
        while x < w {
            if isDark(x, y) {
                if x < minX { minX = x }
                if x > maxX { maxX = x }
                if y < minY { minY = y }
                if y > maxY { maxY = y }
            }
            x += 2
        }
        y += 2
    }
    guard maxX >= 0 else { print("\(f)\tVIDE"); continue }

    let m = 60
    let cx = max(0, minX - m)
    let cy = max(0, minY - m)
    let cw = min(w - cx, maxX - minX + 2 * m)
    let ch = min(h - cy, maxY - minY + 2 * m)
    guard let crop = ctx.makeImage(croppingTo: CGRect(x: cx, y: cy, width: cw, height: ch)) else {
        print("\(f)\tERREUR crop")
        continue
    }

    let handler = VNImageRequestHandler(cgImage: crop, options: [:])
    let req = VNDetectBarcodesRequest()
    try? handler.perform([req])
    let results = req.results ?? []
    if results.isEmpty {
        print("\(f)\tAUCUN CODE DETECTE (crop \(cw)x\(ch))")
    } else {
        let parts = results.map { "\($0.payloadStringValue ?? "nil") [\($0.symbology.rawValue)]" }
        print("\(f)\t" + parts.joined(separator: " | "))
    }
}
