import Foundation
import Vision
import CoreImage

let dir = CommandLine.arguments[1]
let fm = FileManager.default
guard let files = try? fm.contentsOfDirectory(atPath: dir).filter({ $0.hasSuffix(".png") }).sorted() else {
    print("ERREUR lecture dossier")
    exit(1)
}

for f in files {
    let url = URL(fileURLWithPath: dir).appendingPathComponent(f)
    guard let ci = CIImage(contentsOf: url) else {
        print("\(f)\tERREUR image illisible")
        continue
    }
    let handler = VNImageRequestHandler(ciImage: ci, options: [:])
    let req = VNDetectBarcodesRequest()
    do {
        try handler.perform([req])
    } catch {
        print("\(f)\tERREUR vision: \(error.localizedDescription)")
        continue
    }
    let results = (req.results as? [VNBarcodeObservation]) ?? []
    if results.isEmpty {
        print("\(f)\tAUCUN CODE DETECTE")
    } else {
        let parts = results.map { obs -> String in
            let payload = obs.payloadStringValue ?? "nil"
            let sym = obs.symbology.rawValue
            return "\(payload) [\(sym)]"
        }
        print("\(f)\t" + parts.joined(separator: " | "))
    }
}
