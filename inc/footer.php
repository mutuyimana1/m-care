<footer id="footer" class="color color-secondary short">
			
				<div class="footer-copyright">
					<div class="container">
						<div class="row">
							<div class="col-lg-12 text-center">
								<p>
									<?php if (!empty($com_address)): ?><i class="fa fa-map-marker"></i> <?php echo htmlspecialchars($com_address); ?> <span class="separator">|</span> <?php endif; ?>
									<?php if (!empty($com_contact)): ?><i class="fa fa-phone"></i> <?php echo htmlspecialchars($com_contact); ?> <span class="separator">|</span> <?php endif; ?>
									<?php if (!empty($com_email)): ?><i class="fa fa-envelope"></i> <a href="mailto:<?php echo htmlspecialchars($com_email); ?>"><?php echo htmlspecialchars($com_email); ?></a><?php endif; ?>
								</p>
								<p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($com_name ?? 'M-CARE'); ?>. All rights reserved.</p>
							</div>
						</div>
					</div>
				</div>
			</footer>
