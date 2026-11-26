import Foundation
import CoreGraphics
import ImageIO
import Vision

// Scanne tous les shot_*.png du dossier et affiche les codes lus
let dir = CommandLine.arguments.count > 1 ? CommandLine.arguments[1] : "."
let fm = FileManager.default
guard let files = try? fm.contentsOfDirectory(atPath: dir).filter({ $0.hasPrefix("shot_") && $0.hasSuffix(".png") }).sorted() else {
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
    let handler = VNImageRequestHandler(cgImage: img, options: [:])
    let req = VNDetectBarcodesRequest()
    try? handler.perform([req])
    let results = req.results ?? []
    if results.isEmpty {
        print("\(f)\tAUCUN CODE DETECTE")
    } else {
        let parts = results.map { "\($0.payloadStringValue ?? "nil") [\($0.symbology.rawValue)]" }
        print("\(f)\t" + parts.joined(separator: " | "))
    }
}
