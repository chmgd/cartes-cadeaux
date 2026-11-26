import Foundation
import CoreImage
import CoreGraphics
import Vision

let dir = CommandLine.arguments.count > 1 ? CommandLine.arguments[1] : "."

// 1. Reference QR via CoreImage pour valider le pipeline Vision
let qrFilter = CIFilter(name: "CIQRCodeGenerator")
qrFilter?.setValue("Pipeline-OK".data(using: .utf8), forKey: "inputMessage")
if let qr = qrFilter?.outputImage {
    let scaled = qr.transformed(by: CGAffineTransform(scaleX: 8, y: 8))
    let ctx = CIContext()
    if let cg = ctx.createCGImage(scaled, from: scaled.extent) {
        let handler = VNImageRequestHandler(cgImage: cg, options: [:])
        let req = VNDetectBarcodesRequest()
        try? handler.perform([req])
        let r = req.results?.first
        print("reference QR:\t\(r?.payloadStringValue ?? "AUCUN") [\(r?.symbology.rawValue ?? "-")]")
    }
}

// 2. Aplatit chaque PNG sur fond blanc puis scanne
let fm = FileManager.default
guard let files = try? fm.contentsOfDirectory(atPath: dir).filter({ $0.hasSuffix(".png") && !$0.hasPrefix("ref_") }).sorted() else {
    print("ERREUR lecture dossier")
    exit(1)
}

func flattenAndScan(_ path: URL) {
    guard let src = CGImageSourceCreateWithURL(path as CFURL, nil),
          let img = CGImageSourceCreateImageAtIndex(src, 0, nil) else {
        print("\(path.lastPathComponent)\tERREUR lecture")
        return
    }
    let w = img.width
    let h = img.height
    let cs = CGColorSpace(name: CGColorSpace.sRGB)!
    let ctx = CGContext(data: nil, width: w, height: h, bitsPerComponent: 8, bytesPerRow: 0,
                        space: cs, bitmapInfo: CGImageAlphaInfo.noneSkipFirst.rawValue)!
    ctx.setFillColor(CGColor(red: 1, green: 1, blue: 1, alpha: 1))
    ctx.fill(CGRect(x: 0, y: 0, width: w, height: h))
    ctx.draw(img, in: CGRect(x: 0, y: 0, width: w, height: h))
    let flat = ctx.makeImage()!

    let handler = VNImageRequestHandler(cgImage: flat, options: [:])
    let req = VNDetectBarcodesRequest()
    try? handler.perform([req])
    let results = req.results ?? []
    if results.isEmpty {
        print("\(path.lastPathComponent)\tAUCUN CODE DETECTE")
    } else {
        let parts = results.map { "\($0.payloadStringValue ?? "nil") [\($0.symbology.rawValue)]" }
        print("\(path.lastPathComponent)\t" + parts.joined(separator: " | "))
    }
}

for f in files {
    flattenAndScan(URL(fileURLWithPath: dir).appendingPathComponent(f))
}
