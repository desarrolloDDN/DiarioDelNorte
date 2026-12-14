// Genera los íconos y pantallas de arranque de la app a partir de assets/logo.png.
// Uso, dentro de app/:  swift assets/make-icons.swift
import CoreGraphics
import Foundation
import ImageIO
import UniformTypeIdentifiers

let space = CGColorSpace(name: CGColorSpace.sRGB)!
let white = CGColor(colorSpace: space, components: [1, 1, 1, 1])!

func load(_ path: String) -> CGImage {
    let source = CGImageSourceCreateWithURL(URL(fileURLWithPath: path) as CFURL, nil)!
    return CGImageSourceCreateImageAtIndex(source, 0, nil)!
}

let logo = load("assets/logo.png")

func context(_ width: Int, _ height: Int, opaque: Bool) -> CGContext {
    let alpha: CGImageAlphaInfo = opaque ? .noneSkipLast : .premultipliedLast
    let c = CGContext(data: nil, width: width, height: height, bitsPerComponent: 8, bytesPerRow: width * 4, space: space, bitmapInfo: alpha.rawValue)!
    c.interpolationQuality = .high
    return c
}

func save(_ c: CGContext, _ path: String) {
    try? FileManager.default.createDirectory(atPath: (path as NSString).deletingLastPathComponent, withIntermediateDirectories: true)
    let destination = CGImageDestinationCreateWithURL(URL(fileURLWithPath: path) as CFURL, UTType.png.identifier as CFString, 1, nil)!
    CGImageDestinationAddImage(destination, c.makeImage()!, nil)
    precondition(CGImageDestinationFinalize(destination), path)
}

enum Shape { case full, rounded, circle }

/// Fondo blanco con el logo centrado; `scale` es su tamaño respecto al lado menor.
func draw(_ path: String, _ width: Int, _ height: Int, scale: CGFloat, shape: Shape = .full, opaque: Bool = true) {
    let c = context(width, height, opaque: opaque)
    let canvas = CGRect(x: 0, y: 0, width: width, height: height)
    let side = CGFloat(min(width, height))
    if shape != .full {
        let inner = canvas.insetBy(dx: side * 0.04, dy: side * 0.04)
        let radius = shape == .circle ? inner.width / 2 : side * 0.18
        c.addPath(CGPath(roundedRect: inner, cornerWidth: radius, cornerHeight: radius, transform: nil))
        c.clip()
    }
    c.setFillColor(white)
    c.fill(canvas)
    let size = side * scale
    c.draw(logo, in: CGRect(x: (CGFloat(width) - size) / 2, y: (CGFloat(height) - size) / 2, width: size, height: size))
    save(c, path)
}

/// Silueta blanca sobre transparente: Android exige así el ícono de las notificaciones.
func silhouette(_ path: String, _ side: Int) {
    let c = context(side, side, opaque: false)
    c.setFillColor(white)
    c.fill(CGRect(x: 0, y: 0, width: side, height: side))
    let size = CGFloat(side) * 1.08
    c.draw(logo, in: CGRect(x: (CGFloat(side) - size) / 2, y: (CGFloat(side) - size) / 2, width: size, height: size))
    let pixels = c.data!.bindMemory(to: UInt8.self, capacity: side * side * 4)
    for i in stride(from: 0, to: side * side * 4, by: 4) {
        let alpha = 255 - min(pixels[i], pixels[i + 1], pixels[i + 2])
        for channel in 0..<4 { pixels[i + channel] = alpha }
    }
    save(c, path)
}

// iOS (sin transparencia, Apple la rechaza) y fichas de las tiendas.
draw("ios/App/App/Assets.xcassets/AppIcon.appiconset/AppIcon-512@2x.png", 1024, 1024, scale: 0.86)
draw("assets/play-icon-512.png", 512, 512, scale: 0.86)

// Android
let res = "android/app/src/main/res"
let densities: [(String, CGFloat)] = [("mdpi", 1), ("hdpi", 1.5), ("xhdpi", 2), ("xxhdpi", 3), ("xxxhdpi", 4)]
for (name, factor) in densities {
    let legacy = Int(48 * factor)
    let adaptive = Int(108 * factor)
    draw("\(res)/mipmap-\(name)/ic_launcher.png", legacy, legacy, scale: 0.78, shape: .rounded, opaque: false)
    draw("\(res)/mipmap-\(name)/ic_launcher_round.png", legacy, legacy, scale: 0.68, shape: .circle, opaque: false)
    // Android recorta los bordes del ícono adaptable: el logo va más pequeño.
    draw("\(res)/mipmap-\(name)/ic_launcher_foreground.png", adaptive, adaptive, scale: 0.56)
    silhouette("\(res)/drawable-\(name)/ic_stat_notify.png", Int(24 * factor))
}

// Pantallas de arranque: se conserva el tamaño de cada archivo existente.
var splashes: [String] = []
for folder in try FileManager.default.contentsOfDirectory(atPath: res) where folder.hasPrefix("drawable") {
    let path = "\(res)/\(folder)/splash.png"
    if FileManager.default.fileExists(atPath: path) { splashes.append(path) }
}
let iosSplash = "ios/App/App/Assets.xcassets/Splash.imageset"
for file in try FileManager.default.contentsOfDirectory(atPath: iosSplash) where file.hasSuffix(".png") {
    splashes.append("\(iosSplash)/\(file)")
}
for path in splashes {
    let current = load(path)
    // En iPhone la imagen cuadrada se recorta a los lados: logo más pequeño.
    draw(path, current.width, current.height, scale: path.hasPrefix("ios") ? 0.2 : 0.4)
}
print("Íconos y \(splashes.count) pantallas de arranque generados.")
